<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Services;

use KarnoWeb\TenantUi\Definitions\ThemeDefinition;
use KarnoWeb\TenantUi\Exceptions\TenantUiException;
use KarnoWeb\TenantUi\Registries\ThemeRegistry;

final readonly class ThemeLineageService
{
    public function __construct(
        private ThemeRegistry $themes,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) config('tenant-ui.inheritance.enabled', true);
    }

    /**
     * Child → root. When inheritance is disabled, only the theme itself.
     *
     * @return list<string>
     */
    public function lineage(string $themeKey): array
    {
        $this->themes->get($themeKey);

        if (! $this->enabled()) {
            return [$themeKey];
        }

        $lineage = [];
        $visited = [];
        $current = $themeKey;

        while ($current !== null) {
            if (isset($visited[$current])) {
                throw new TenantUiException(
                    "Theme lineage cycle detected at [{$current}]."
                );
            }

            if (! $this->themes->has($current)) {
                throw new TenantUiException(
                    "Theme [{$themeKey}] references missing parent [{$current}]."
                );
            }

            $visited[$current] = true;
            $lineage[] = $current;
            $current = $this->themes->get($current)->parent;
        }

        return $lineage;
    }

    /**
     * Lineage without the theme itself (parent → root).
     *
     * @return list<string>
     */
    public function ancestors(string $themeKey): array
    {
        return array_values(array_slice($this->lineage($themeKey), 1));
    }

    /**
     * Root → child, for catalog / UI trees.
     *
     * @return list<string>
     */
    public function lineageFromRoot(string $themeKey): array
    {
        return array_values(array_reverse($this->lineage($themeKey)));
    }

    /**
     * @return list<string>
     */
    public function effectiveCapabilities(string $themeKey): array
    {
        $theme = $this->themes->get($themeKey);

        if (
            ! $this->enabled()
            || ! (bool) config('tenant-ui.inheritance.merge_capabilities', true)
        ) {
            return array_values($theme->capabilities);
        }

        $merged = [];

        foreach (array_reverse($this->lineage($themeKey)) as $key) {
            foreach ($this->themes->get($key)->capabilities as $capability) {
                $merged[$capability] = true;
            }
        }

        return array_keys($merged);
    }

    public function effectiveThemeDefinition(string $themeKey): ThemeDefinition
    {
        $theme = $this->themes->get($themeKey);

        if (! $this->enabled()) {
            return $theme;
        }

        $layout = $theme->layout;
        $bladeLayout = $theme->bladeLayout;
        $mergeBladeLayout = (bool) config(
            'tenant-ui.inheritance.merge_blade_layout',
            false
        );

        foreach ($this->lineage($themeKey) as $key) {
            $ancestor = $this->themes->get($key);

            if ($layout === '' && $ancestor->layout !== '') {
                $layout = $ancestor->layout;
            }

            if (
                $mergeBladeLayout
                && ($bladeLayout === null || $bladeLayout === '')
                && $ancestor->bladeLayout !== null
                && $ancestor->bladeLayout !== ''
            ) {
                $bladeLayout = $ancestor->bladeLayout;
            }
        }

        return new ThemeDefinition(
            key: $theme->key,
            label: $theme->label,
            layout: $layout !== '' ? $layout : $theme->layout,
            capabilities: $this->effectiveCapabilities($themeKey),
            bladeLayout: $bladeLayout,
            meta: $theme->meta,
            parent: $theme->parent,
        );
    }

    public function assertParentsExist(): void
    {
        foreach ($this->themes->all() as $theme) {
            if ($theme->parent !== null && ! $this->themes->has($theme->parent)) {
                throw new TenantUiException(
                    "Theme [{$theme->key}] parent [{$theme->parent}] is not registered."
                );
            }
        }
    }

    public function assertAcyclic(): void
    {
        foreach (array_keys($this->themes->all()) as $themeKey) {
            $this->lineage($themeKey);
        }
    }

    public function assertMaxDepth(?int $max = null): void
    {
        $max ??= (int) config('tenant-ui.inheritance.max_depth', 5);

        foreach (array_keys($this->themes->all()) as $themeKey) {
            $depth = count($this->lineage($themeKey)) - 1;

            if ($depth > $max) {
                throw new TenantUiException(
                    "Theme [{$themeKey}] lineage depth [{$depth}] exceeds max_depth [{$max}]."
                );
            }
        }
    }

    /**
     * @return list<string>
     */
    public function validationErrors(): array
    {
        $errors = [];

        foreach ($this->themes->all() as $theme) {
            if ($theme->parent !== null && ! $this->themes->has($theme->parent)) {
                $errors[] =
                    "Theme [{$theme->key}] parent [{$theme->parent}] is not registered.";
            }
        }

        $max = (int) config('tenant-ui.inheritance.max_depth', 5);

        foreach (array_keys($this->themes->all()) as $themeKey) {
            try {
                $lineage = $this->enabled()
                    ? $this->lineageIgnoringEnabledFlag($themeKey)
                    : [$themeKey];
            } catch (TenantUiException $exception) {
                $errors[] = $exception->getMessage();

                continue;
            }

            $depth = count($lineage) - 1;

            if ($depth > $max) {
                $errors[] =
                    "Theme [{$themeKey}] lineage depth [{$depth}] exceeds max_depth [{$max}].";
            }
        }

        return $errors;
    }

    /**
     * Doctor always validates the parent graph, even if inheritance is disabled.
     *
     * @return list<string>
     */
    private function lineageIgnoringEnabledFlag(string $themeKey): array
    {
        $lineage = [];
        $visited = [];
        $current = $themeKey;

        while ($current !== null) {
            if (isset($visited[$current])) {
                throw new TenantUiException(
                    "Theme lineage cycle detected at [{$current}]."
                );
            }

            if (! $this->themes->has($current)) {
                throw new TenantUiException(
                    "Theme [{$themeKey}] references missing parent [{$current}]."
                );
            }

            $visited[$current] = true;
            $lineage[] = $current;
            $current = $this->themes->get($current)->parent;
        }

        return $lineage;
    }
}
