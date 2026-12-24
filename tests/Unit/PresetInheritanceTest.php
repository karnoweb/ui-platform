<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Unit;

use KarnoWeb\TenantUi\Definitions\PresetDefinition;
use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Models\TenantUiConfig;
use KarnoWeb\TenantUi\Registries\PresetRegistry;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\TenantUiResolver;
use KarnoWeb\TenantUi\Tests\TestCase;

final class PresetInheritanceTest extends TestCase
{
    public function test_child_preset_inherits_missing_slots_from_parent(): void
    {
        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'header-grandchild',
            type: 'header',
            scope: VariantDefinition::SCOPE_GLOBAL,
            label: 'Header Grandchild',
            themeKey: 'modern-grandchild',
        ));

        app(PresetRegistry::class)->register(new PresetDefinition(
            key: 'core-default',
            label: 'Core Default',
            supportedThemes: ['core'],
            components: [
                'header' => 'header-default',
                'footer' => 'footer-2',
            ],
        ));

        app(PresetRegistry::class)->register(new PresetDefinition(
            key: 'grandchild-brand',
            label: 'Grandchild Brand',
            supportedThemes: ['modern-grandchild'],
            components: [
                'header' => 'header-grandchild',
            ],
            parentPreset: 'core-default',
        ));

        $resolved = app(TenantUiResolver::class)->resolve(new TenantUiConfig([
            'tenant_key' => 't1',
            'theme_key' => 'modern-grandchild',
            'preset_key' => 'grandchild-brand',
            'overrides' => [],
            'draft_revision' => 1,
        ]));

        $this->assertSame('header-grandchild', $resolved['components']['header']);
        $this->assertSame('footer-2', $resolved['components']['footer']);
    }
}
