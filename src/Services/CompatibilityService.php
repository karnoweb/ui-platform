<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Services;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\CompatibilityException;
use KarnoWeb\TenantUi\Registries\VariantRegistry;

final readonly class CompatibilityService
{
    public function __construct(
        private VariantRegistry $variants,
        private VariantCompatibilityChecks $checks,
        private ThemeLineageService $lineage,
        private VariantResolver $resolver,
    ) {
    }

    public function assertVariant(
        string $tenantKey,
        string $themeKey,
        string $variantKey,
        string $expectedScope,
        string $expectedType,
        ?string $pageType = null,
    ): VariantDefinition {
        $variant = $this->variants->get($variantKey);

        $this->checks->assert(
            $tenantKey,
            $themeKey,
            $variant,
            $expectedScope,
            $expectedType,
            $pageType,
        );

        if ($this->isDirectlyOwnedOrLegacy($themeKey, $variant)) {
            return $variant;
        }

        try {
            $this->resolver->assertInheritedVariantAllowed(
                $tenantKey,
                $themeKey,
                $variant,
                $expectedScope,
                $expectedType,
                $pageType,
            );
        } catch (CompatibilityException $exception) {
            if (
                ! $this->lineage->enabled()
                || (bool) config('tenant-ui.inheritance.strict_published_variants', false)
            ) {
                throw new CompatibilityException(
                    "Variant [{$variantKey}] is not compatible with theme [{$themeKey}]."
                );
            }

            throw $exception;
        }

        return $variant;
    }

    public function assertVariantForTheme(
        string $tenantKey,
        string $themeKey,
        string $variantKey,
        string $expectedScope,
        string $expectedType,
        ?string $pageType = null,
    ): VariantDefinition {
        return $this->assertVariant(
            $tenantKey,
            $themeKey,
            $variantKey,
            $expectedScope,
            $expectedType,
            $pageType,
        );
    }

    public function isSelectable(VariantDefinition $variant): bool
    {
        return $variant->status === VariantDefinition::STATUS_ACTIVE;
    }

    private function isDirectlyOwnedOrLegacy(
        string $themeKey,
        VariantDefinition $variant,
    ): bool {
        if ($variant->themeKey === null) {
            return true;
        }

        return $variant->themeKey === $themeKey;
    }
}
