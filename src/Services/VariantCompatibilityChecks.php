<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Services;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\CompatibilityException;
use KarnoWeb\TenantUi\Support\ModuleResolverGate;

final readonly class VariantCompatibilityChecks
{
    public function __construct(
        private ThemeLineageService $lineage,
        private ModuleResolverGate $modules,
    ) {
    }

    public function assert(
        string $tenantKey,
        string $themeKey,
        VariantDefinition $variant,
        string $expectedScope,
        string $expectedType,
        ?string $pageType = null,
    ): void {
        if ($variant->status === VariantDefinition::STATUS_DISABLED) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] is disabled."
            );
        }

        if ($variant->scope !== $expectedScope) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] must have scope [{$expectedScope}]."
            );
        }

        if ($variant->type !== $expectedType) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] belongs to type [{$variant->type}], not [{$expectedType}]."
            );
        }

        if (
            $pageType !== null
            && $variant->allowedPageTypes !== []
            && ! in_array($pageType, $variant->allowedPageTypes, true)
        ) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] is not allowed on page type [{$pageType}]."
            );
        }

        foreach ($variant->requiresModules as $module) {
            if (! $this->modules->enabled($tenantKey, $module)) {
                throw new CompatibilityException(
                    "Variant [{$variant->key}] requires module [{$module}]."
                );
            }
        }

        $theme = $this->lineage->effectiveThemeDefinition($themeKey);

        if (
            $variant->supportedLayouts !== []
            && ! in_array($theme->layout, $variant->supportedLayouts, true)
        ) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] does not support layout [{$theme->layout}]."
            );
        }

        $capabilities = $this->lineage->effectiveCapabilities($themeKey);

        foreach ($variant->requiredThemeCapabilities as $capability) {
            if (! in_array($capability, $capabilities, true)) {
                throw new CompatibilityException(
                    "Variant [{$variant->key}] requires theme capability [{$capability}]."
                );
            }
        }
    }

    public function passes(
        string $tenantKey,
        string $themeKey,
        VariantDefinition $variant,
        string $expectedScope,
        string $expectedType,
        ?string $pageType = null,
    ): bool {
        try {
            $this->assert(
                $tenantKey,
                $themeKey,
                $variant,
                $expectedScope,
                $expectedType,
                $pageType,
            );

            return true;
        } catch (CompatibilityException) {
            return false;
        }
    }
}
