<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\View;
use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\ConfigurationException;
use KarnoWeb\TenantUi\Registries\DataProviderRegistry;
use KarnoWeb\TenantUi\Registries\PageTypeRegistry;
use KarnoWeb\TenantUi\Registries\PresetRegistry;
use KarnoWeb\TenantUi\Registries\ThemeRegistry;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\BladeRenderer;
use KarnoWeb\TenantUi\Services\ThemeLineageService;
use KarnoWeb\TenantUi\Services\VariantResolver;

final class DoctorCommand extends Command
{
    protected $signature = 'tenant-ui:doctor';

    protected $description = 'Validate tenant UI registry configuration.';

    public function handle(
        ThemeRegistry $themes,
        PresetRegistry $presets,
        VariantRegistry $variants,
        PageTypeRegistry $pageTypes,
        DataProviderRegistry $providers,
        ThemeLineageService $lineage,
        VariantResolver $resolver,
        BladeRenderer $renderer,
    ): int {
        $errors = [];

        foreach ((array) config('tenant-ui.defaults.components', []) as $type => $variantKey) {
            if ($variantKey === null) {
                continue;
            }

            if (! $variants->has($variantKey)) {
                $errors[] = "Default [{$type}] references missing variant [{$variantKey}].";
            }
        }

        foreach ($lineage->validationErrors() as $error) {
            $errors[] = $error;
        }

        foreach ($presets->all() as $preset) {
            foreach ($preset->supportedThemes as $themeKey) {
                if (! $themes->has($themeKey)) {
                    $errors[] =
                        "Preset [{$preset->key}] references missing theme [{$themeKey}].";
                }
            }

            if (
                $preset->parentPreset !== null
                && ! $presets->has($preset->parentPreset)
            ) {
                $errors[] =
                    "Preset [{$preset->key}] parent preset [{$preset->parentPreset}] is not registered.";
            }

            $visited = [];
            $current = $preset;

            while ($current !== null) {
                if (isset($visited[$current->key])) {
                    $errors[] =
                        "Preset lineage cycle detected at [{$current->key}].";
                    break;
                }

                $visited[$current->key] = true;

                if ($current->parentPreset === null || ! $presets->has($current->parentPreset)) {
                    break;
                }

                $current = $presets->get($current->parentPreset);
            }

            foreach ($preset->components as $type => $variantKey) {
                if (! $variants->has($variantKey)) {
                    $errors[] =
                        "Preset [{$preset->key}] references missing variant [{$variantKey}].";

                    continue;
                }

                $variant = $variants->get($variantKey);

                if ($variant->scope !== VariantDefinition::SCOPE_GLOBAL) {
                    $errors[] =
                        "Preset [{$preset->key}] variant [{$variantKey}] is not global.";
                }

                if ($variant->type !== $type) {
                    $errors[] =
                        "Preset [{$preset->key}] maps [{$type}] to incompatible variant [{$variantKey}].";
                }
            }
        }

        foreach ($variants->all() as $variant) {
            if (
                $variant->themeKey !== null
                && ! $themes->has($variant->themeKey)
            ) {
                $errors[] =
                    "Variant [{$variant->key}] references missing owner theme [{$variant->themeKey}].";
            }

            if (
                $variant->bladeView !== null
                && ! View::exists($variant->bladeView)
            ) {
                $errors[] =
                    "Variant [{$variant->key}] references missing view [{$variant->bladeView}].";
            }

            if (
                $variant->themeKey === null
                && $variant->requiredThemeCapabilities !== []
                && $lineage->enabled()
            ) {
                $this->warn(
                    "Variant [{$variant->key}] uses legacy requiredThemeCapabilities; consider setting themeKey for lineage ownership."
                );
            }
        }

        foreach ($pageTypes->all() as $pageType) {
            foreach (array_keys($pageType->sectionRules) as $sectionType) {
                $hasVariant = false;

                foreach ($variants->byType(
                    $sectionType,
                    VariantDefinition::SCOPE_SECTION
                ) as $variant) {
                    $hasVariant = true;
                    break;
                }

                if (! $hasVariant) {
                    $this->warn(
                        "Page type [{$pageType->key}] allows [{$sectionType}] but no section variant is registered."
                    );
                }
            }
        }

        foreach ($providers->all() as $key => $providerClass) {
            if (! class_exists($providerClass)) {
                $errors[] = "Data provider [{$key}] class [{$providerClass}] does not exist.";
            }
        }

        $this->checkInheritanceResolve(
            $themes,
            $pageTypes,
            $variants,
            $resolver,
            $renderer,
            $errors,
        );

        if ($errors === []) {
            $this->info('Tenant UI registry is healthy.');

            return self::SUCCESS;
        }

        foreach ($errors as $error) {
            $this->error($error);
        }

        return self::FAILURE;
    }

    /**
     * @param  list<string>  $errors
     */
    private function checkInheritanceResolve(
        ThemeRegistry $themes,
        PageTypeRegistry $pageTypes,
        VariantRegistry $variants,
        VariantResolver $resolver,
        BladeRenderer $renderer,
        array &$errors,
    ): void {
        $tenantKey = (string) (config('tenant-ui.defaults.theme') ?: 'doctor');
        $sectionTypes = [];

        foreach ($pageTypes->all() as $pageType) {
            foreach (array_keys($pageType->sectionRules) as $sectionType) {
                $sectionTypes[$sectionType] = true;
            }
        }

        $globalTypes = array_keys(array_filter(
            (array) config('tenant-ui.defaults.components', []),
            static fn (mixed $value): bool => true
        ));

        foreach ($themes->all() as $theme) {
            foreach (array_keys($sectionTypes) as $sectionType) {
                try {
                    $effective = $resolver->resolveForTheme(
                        $tenantKey,
                        $theme->key,
                        VariantDefinition::SCOPE_SECTION,
                        $sectionType,
                    );
                } catch (ConfigurationException $exception) {
                    $this->warn($exception->getMessage());

                    return;
                }

                if ($effective === null) {
                    $message =
                        "Theme [{$theme->key}] has no effective section variant for type [{$sectionType}].";

                    $this->warn($message);

                    continue;
                }

                $runtime = ['theme' => $theme->key];
                $candidates = $renderer->viewCandidates($runtime, $effective);
                $hasView = false;

                foreach ($candidates as $view) {
                    if (View::exists($view)) {
                        $hasView = true;
                        break;
                    }
                }

                if ($effective->bladeView !== null && ! $hasView) {
                    $errors[] =
                        "Theme [{$theme->key}] effective variant [{$effective->key}] has no existing Blade view.";
                }
            }

            foreach ($globalTypes as $globalType) {
                if (! is_string($globalType)) {
                    continue;
                }

                try {
                    $effective = $resolver->resolveForTheme(
                        $tenantKey,
                        $theme->key,
                        VariantDefinition::SCOPE_GLOBAL,
                        $globalType,
                    );
                } catch (ConfigurationException $exception) {
                    $this->warn($exception->getMessage());

                    return;
                }

                if ($effective === null) {
                    $this->warn(
                        "Theme [{$theme->key}] has no effective global variant for type [{$globalType}]."
                    );
                }
            }

            foreach ($variants->all() as $variant) {
                if ($variant->themeKey !== $theme->key) {
                    continue;
                }

                $sameType = 0;

                foreach ($variants->byType($variant->type, $variant->scope) as $peer) {
                    if ($peer->themeKey === $theme->key) {
                        $sameType++;
                    }
                }

                if ($sameType > 1 && ! isset($variant->meta['priority'])) {
                    $this->warn(
                        "Theme [{$theme->key}] has multiple [{$variant->type}] variants without meta.priority."
                    );
                    break;
                }
            }
        }
    }
}
