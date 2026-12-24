<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Unit;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\DefinitionCatalogService;
use KarnoWeb\TenantUi\Tests\TestCase;

final class DefinitionCatalogInheritanceTest extends TestCase
{
    public function test_catalog_themes_include_parent_and_lineage(): void
    {
        $themes = app(DefinitionCatalogService::class)->all()['themes'];
        $byKey = [];

        foreach ($themes as $theme) {
            $byKey[$theme['key']] = $theme;
        }

        $this->assertSame('modern-child', $byKey['modern-grandchild']['parent']);
        $this->assertSame(
            ['core', 'modern-child', 'modern-grandchild'],
            $byKey['modern-grandchild']['lineage'],
        );
        $this->assertNull($byKey['modern']['parent']);
    }

    public function test_variants_for_child_include_inherited_variant(): void
    {
        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'lookbook-core',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Core',
            themeKey: 'core',
        ));

        $catalog = app(DefinitionCatalogService::class);

        $items = $catalog->variantsFor(
            'tenant-1',
            'modern-grandchild',
            VariantDefinition::SCOPE_SECTION,
            'lookbook',
        );

        $this->assertNotEmpty($items);
        $this->assertSame('lookbook-core', $items[0]['key']);
        $this->assertSame('core', $items[0]['owner_theme']);
        $this->assertSame('core', $items[0]['inherited_from']);
        $this->assertTrue($items[0]['is_effective']);

        $effective = $catalog->effectiveFor(
            'tenant-1',
            'modern-grandchild',
            VariantDefinition::SCOPE_SECTION,
            'lookbook',
        );

        $this->assertSame('lookbook-core', $effective['key'] ?? null);
        $this->assertSame('core', $effective['inherited_from'] ?? null);
    }
}
