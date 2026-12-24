<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Services;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\CompatibilityException;
use KarnoWeb\TenantUi\Registries\PageTypeRegistry;
use KarnoWeb\TenantUi\Registries\PresetRegistry;
use KarnoWeb\TenantUi\Registries\ThemeRegistry;
use KarnoWeb\TenantUi\Registries\VariantRegistry;

final readonly class DefinitionCatalogService
{
    public function __construct(
        private ThemeRegistry $themes,
        private PresetRegistry $presets,
        private VariantRegistry $variants,
        private PageTypeRegistry $pageTypes,
        private CompatibilityService $compatibility,
        private ThemeLineageService $lineage,
        private VariantResolver $resolver,
    ) {
    }

    public function all(): array
    {
        return [
            'themes' => array_values(array_map(
                fn ($theme) => [
                    'key' => $theme->key,
                    'label' => $theme->label,
                    'layout' => $theme->layout,
                    'capabilities' => $theme->capabilities,
                    'parent' => $theme->parent,
                    'lineage' => $this->safeLineageFromRoot($theme->key),
                    'meta' => $theme->meta,
                ],
                $this->themes->all(),
            )),

            'presets' => array_values(array_map(
                fn ($preset) => [
                    'key' => $preset->key,
                    'label' => $preset->label,
                    'supported_themes' => $preset->supportedThemes,
                    'components' => $preset->components,
                    'parent_preset' => $preset->parentPreset,
                    'meta' => $preset->meta,
                ],
                $this->presets->all(),
            )),

            'page_types' => array_values(array_map(
                fn ($type) => [
                    'key' => $type->key,
                    'label' => $type->label,
                    'section_rules' => $type->sectionRules,
                    'meta' => $type->meta,
                ],
                $this->pageTypes->all(),
            )),
        ];
    }

    public function variantsFor(
        string $tenantKey,
        string $themeKey,
        string $scope,
        ?string $type = null,
        ?string $pageType = null,
    ): array {
        $items = [];
        $effectiveKey = null;

        if ($type !== null) {
            $effectiveKey = $this->resolver->resolveForTheme(
                $tenantKey,
                $themeKey,
                $scope,
                $type,
                $pageType,
            )?->key;
        }

        foreach ($this->variants->all() as $variant) {
            if ($variant->scope !== $scope) {
                continue;
            }

            if ($type !== null && $variant->type !== $type) {
                continue;
            }

            if (! $this->compatibility->isSelectable($variant)) {
                continue;
            }

            try {
                $this->compatibility->assertVariant(
                    tenantKey: $tenantKey,
                    themeKey: $themeKey,
                    variantKey: $variant->key,
                    expectedScope: $scope,
                    expectedType: $variant->type,
                    pageType: $pageType,
                );
            } catch (CompatibilityException) {
                continue;
            }

            $items[] = [
                'key' => $variant->key,
                'type' => $variant->type,
                'scope' => $variant->scope,
                'label' => $variant->label,
                'config_fields' => $variant->configFields,
                'translation_fields' => $variant->translationFields,
                'optional_modules' => $variant->optionalModules,
                'status' => $variant->status,
                'meta' => $variant->meta,
                'owner_theme' => $variant->themeKey,
                'inherited_from' => $this->inheritedFrom($themeKey, $variant),
                'theme_key' => $themeKey,
                'is_effective' => $effectiveKey !== null && $variant->key === $effectiveKey,
            ];
        }

        return $items;
    }

    /**
     * @return array{key: string, label: string, owner_theme: ?string, inherited_from: ?string, theme_key: string}|null
     */
    public function effectiveFor(
        string $tenantKey,
        string $themeKey,
        string $scope,
        string $type,
        ?string $pageType = null,
    ): ?array {
        $variant = $this->resolver->resolveForTheme(
            $tenantKey,
            $themeKey,
            $scope,
            $type,
            $pageType,
        );

        if ($variant === null) {
            return null;
        }

        return [
            'key' => $variant->key,
            'label' => $variant->label,
            'owner_theme' => $variant->themeKey,
            'inherited_from' => $this->inheritedFrom($themeKey, $variant),
            'theme_key' => $themeKey,
        ];
    }

    private function inheritedFrom(string $themeKey, VariantDefinition $variant): ?string
    {
        if ($variant->themeKey === null || $variant->themeKey === $themeKey) {
            return null;
        }

        try {
            if (in_array($variant->themeKey, $this->lineage->ancestors($themeKey), true)) {
                return $variant->themeKey;
            }
        } catch (\Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function safeLineageFromRoot(string $themeKey): array
    {
        try {
            return $this->lineage->lineageFromRoot($themeKey);
        } catch (\Throwable) {
            return [$themeKey];
        }
    }
}
