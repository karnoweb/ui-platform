<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Services;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\CompatibilityException;
use KarnoWeb\TenantUi\Models\UiPage;
use KarnoWeb\TenantUi\Models\UiPageSection;

final readonly class ThemeMigrationService
{
    public function __construct(
        private CompatibilityService $compatibility,
        private VariantResolver $resolver,
    ) {
    }

    /**
     * @param  list<array{type?: string, variant?: string}>  $sections
     * @return list<array{type: string, variant: string, suggested_variant: ?string, changed: bool}>
     */
    public function proposeSectionVariantMap(
        string $tenantKey,
        string $toTheme,
        array $sections,
        ?string $pageType = null,
    ): array {
        $map = [];

        foreach ($sections as $section) {
            $type = (string) ($section['type'] ?? '');
            $variant = (string) ($section['variant'] ?? '');
            $suggested = $variant;
            $changed = false;

            $valid = false;

            try {
                $this->compatibility->assertVariant(
                    tenantKey: $tenantKey,
                    themeKey: $toTheme,
                    variantKey: $variant,
                    expectedScope: VariantDefinition::SCOPE_SECTION,
                    expectedType: $type,
                    pageType: $pageType,
                );
                $valid = true;
            } catch (CompatibilityException) {
                $valid = false;
            }

            if (! $valid) {
                $effective = $this->resolver->resolveForTheme(
                    $tenantKey,
                    $toTheme,
                    VariantDefinition::SCOPE_SECTION,
                    $type,
                    $pageType,
                );

                $suggested = $effective?->key;
                $changed = $suggested !== null && $suggested !== $variant;
            }

            $map[] = [
                'type' => $type,
                'variant' => $variant,
                'suggested_variant' => $suggested,
                'changed' => $changed,
            ];
        }

        return $map;
    }

    /**
     * @param  list<array{type?: string, variant?: string}>  $sections
     * @return list<array{type: string, variant: string, suggested_variant: ?string}>
     */
    public function ambiguousSections(
        string $tenantKey,
        string $toTheme,
        array $sections,
        ?string $pageType = null,
    ): array {
        $ambiguous = [];

        foreach ($this->proposeSectionVariantMap($tenantKey, $toTheme, $sections, $pageType) as $row) {
            if ($row['suggested_variant'] === null) {
                $ambiguous[] = [
                    'type' => $row['type'],
                    'variant' => $row['variant'],
                    'suggested_variant' => null,
                ];
            }
        }

        return $ambiguous;
    }

    /**
     * Remap draft section variant keys only. Published snapshots stay immutable.
     *
     * @return list<array{page_key: string, type: string, from: string, to: string}>
     */
    public function remapDraftPagesForThemeChange(
        string $tenantKey,
        string $toTheme,
    ): array {
        $changes = [];

        $pages = UiPage::query()
            ->where('tenant_key', $tenantKey)
            ->with('sections')
            ->get();

        foreach ($pages as $page) {
            foreach ($page->sections as $section) {
                /** @var UiPageSection $section */
                $map = $this->proposeSectionVariantMap(
                    $tenantKey,
                    $toTheme,
                    [[
                        'type' => $section->type,
                        'variant' => $section->variant_key,
                    ]],
                    $page->type,
                );

                $row = $map[0];

                if (! $row['changed'] || $row['suggested_variant'] === null) {
                    continue;
                }

                $section->variant_key = $row['suggested_variant'];
                $section->save();

                $changes[] = [
                    'page_key' => $page->page_key,
                    'type' => $section->type,
                    'from' => $row['variant'],
                    'to' => $row['suggested_variant'],
                ];
            }
        }

        return $changes;
    }
}
