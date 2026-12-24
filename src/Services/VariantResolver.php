<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Services;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\CompatibilityException;
use KarnoWeb\TenantUi\Registries\VariantRegistry;

final readonly class VariantResolver
{
    public function __construct(
        private VariantRegistry $variants,
        private ThemeLineageService $lineage,
        private VariantCompatibilityChecks $checks,
    ) {
    }

    public function resolveForTheme(
        string $tenantKey,
        string $themeKey,
        string $scope,
        string $type,
        ?string $pageType = null,
    ): ?VariantDefinition {
        foreach ($this->lineage->lineage($themeKey) as $ancestorTheme) {
            $resolved = $this->firstPassing(
                $tenantKey,
                $themeKey,
                $ancestorTheme,
                $this->sortByPriority($this->ownedVariants($ancestorTheme, $scope, $type)),
                $scope,
                $type,
                $pageType,
            );

            if ($resolved !== null) {
                return $resolved;
            }
        }

        foreach ($this->lineage->lineage($themeKey) as $ancestorTheme) {
            $resolved = $this->firstPassing(
                $tenantKey,
                $themeKey,
                $ancestorTheme,
                $this->legacyCandidates($scope, $type),
                $scope,
                $type,
                $pageType,
            );

            if ($resolved !== null) {
                return $resolved;
            }
        }

        return null;
    }

    public function hasLocalOverride(
        string $themeKey,
        string $scope,
        string $type,
    ): bool {
        return $this->ownedVariants($themeKey, $scope, $type) !== [];
    }

    public function hasCloserOverride(
        string $themeKey,
        ?string $ownerTheme,
        string $scope,
        string $type,
    ): bool {
        foreach ($this->lineage->lineage($themeKey) as $key) {
            if ($ownerTheme !== null && $key === $ownerTheme) {
                return false;
            }

            if ($this->ownedVariants($key, $scope, $type) !== []) {
                return true;
            }

            if ($ownerTheme === null && $key === $themeKey) {
                return false;
            }
        }

        return false;
    }

    public function findOwningThemeForVariant(string $variantKey): ?string
    {
        return $this->variants->get($variantKey)->themeKey;
    }

    public function assertInheritedVariantAllowed(
        string $tenantKey,
        string $themeKey,
        VariantDefinition $variant,
        string $expectedScope,
        string $expectedType,
        ?string $pageType = null,
    ): void {
        if (! $this->lineage->enabled()) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] is not compatible with theme [{$themeKey}]."
            );
        }

        if ((bool) config('tenant-ui.inheritance.strict_published_variants', false)) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] is not registered for theme [{$themeKey}]."
            );
        }

        $owner = $variant->themeKey;
        $lineage = $this->lineage->lineage($themeKey);

        if ($owner !== null && ! in_array($owner, $lineage, true)) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] belongs to theme [{$owner}], which is not in the lineage of [{$themeKey}]."
            );
        }

        if ($owner !== null && $owner !== $themeKey && ! $variant->inherits) {
            throw new CompatibilityException(
                "Variant [{$variant->key}] does not inherit to child themes."
            );
        }

        if ($this->hasCloserOverride($themeKey, $owner, $expectedScope, $expectedType)) {
            $effective = $this->resolveForTheme(
                $tenantKey,
                $themeKey,
                $expectedScope,
                $expectedType,
                $pageType,
            );

            $hint = $effective !== null
                ? " Use [{$effective->key}] instead."
                : '';

            throw new CompatibilityException(
                "Theme [{$themeKey}] overrides type [{$expectedType}]; published variant [{$variant->key}] must be remapped.{$hint}"
            );
        }

        $this->checks->assert(
            $tenantKey,
            $themeKey,
            $variant,
            $expectedScope,
            $expectedType,
            $pageType,
        );
    }

    /**
     * @param  list<VariantDefinition>  $candidates
     */
    private function firstPassing(
        string $tenantKey,
        string $themeKey,
        string $ancestorTheme,
        array $candidates,
        string $scope,
        string $type,
        ?string $pageType,
    ): ?VariantDefinition {
        foreach ($candidates as $variant) {
            if (! $this->checks->passes(
                $tenantKey,
                $themeKey,
                $variant,
                $scope,
                $type,
                $pageType,
            )) {
                continue;
            }

            if (! $this->isSelectableForResolve($themeKey, $ancestorTheme, $variant)) {
                continue;
            }

            return $variant;
        }

        return null;
    }

    /**
     * @return list<VariantDefinition>
     */
    private function legacyCandidates(string $scope, string $type): array
    {
        $legacy = [];

        foreach ($this->variants->byType($type, $scope) as $variant) {
            if ($variant->themeKey !== null) {
                continue;
            }

            $legacy[] = $variant;
        }

        return $this->sortByPriority($legacy);
    }

    /**
     * @return list<VariantDefinition>
     */
    private function ownedVariants(
        string $themeKey,
        string $scope,
        string $type,
    ): array {
        $owned = [];

        foreach ($this->variants->byType($type, $scope) as $variant) {
            if ($variant->themeKey === $themeKey) {
                $owned[] = $variant;
            }
        }

        return $owned;
    }

    private function isSelectableForResolve(
        string $themeKey,
        string $ancestorTheme,
        VariantDefinition $variant,
    ): bool {
        if ($variant->themeKey === null) {
            return true;
        }

        if ($variant->themeKey === $themeKey) {
            return true;
        }

        return $variant->themeKey === $ancestorTheme && $variant->inherits;
    }

    /**
     * @param  list<VariantDefinition>  $variants
     * @return list<VariantDefinition>
     */
    private function sortByPriority(array $variants): array
    {
        $indexed = [];

        foreach (array_values($variants) as $index => $variant) {
            $indexed[] = [$index, $variant];
        }

        usort(
            $indexed,
            static function (array $left, array $right): int {
                $leftPriority = (int) ($left[1]->meta['priority'] ?? 0);
                $rightPriority = (int) ($right[1]->meta['priority'] ?? 0);

                if ($leftPriority !== $rightPriority) {
                    return $rightPriority <=> $leftPriority;
                }

                return $left[0] <=> $right[0];
            }
        );

        return array_map(
            static fn (array $row): VariantDefinition => $row[1],
            $indexed,
        );
    }
}
