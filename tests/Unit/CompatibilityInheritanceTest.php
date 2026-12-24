<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Unit;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\CompatibilityException;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\CompatibilityService;
use KarnoWeb\TenantUi\Tests\TestCase;

final class CompatibilityInheritanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'lookbook-core',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Core',
            themeKey: 'core',
        ));
    }

    public function test_ancestor_variant_is_valid_for_child_theme(): void
    {
        $variant = app(CompatibilityService::class)->assertVariant(
            tenantKey: 'tenant-1',
            themeKey: 'modern-grandchild',
            variantKey: 'lookbook-core',
            expectedScope: VariantDefinition::SCOPE_SECTION,
            expectedType: 'lookbook',
        );

        $this->assertSame('lookbook-core', $variant->key);
    }

    public function test_child_override_rejects_ancestor_variant(): void
    {
        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'lookbook-grandchild',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Grandchild',
            themeKey: 'modern-grandchild',
        ));

        $this->expectException(CompatibilityException::class);

        app(CompatibilityService::class)->assertVariant(
            tenantKey: 'tenant-1',
            themeKey: 'modern-grandchild',
            variantKey: 'lookbook-core',
            expectedScope: VariantDefinition::SCOPE_SECTION,
            expectedType: 'lookbook',
        );
    }

    public function test_strict_published_variants_rejects_alias(): void
    {
        config(['tenant-ui.inheritance.strict_published_variants' => true]);

        $this->expectException(CompatibilityException::class);

        app(CompatibilityService::class)->assertVariant(
            tenantKey: 'tenant-1',
            themeKey: 'modern-grandchild',
            variantKey: 'lookbook-core',
            expectedScope: VariantDefinition::SCOPE_SECTION,
            expectedType: 'lookbook',
        );
    }

    public function test_legacy_theme_without_parent_still_accepts_unscoped_variant(): void
    {
        $variant = app(CompatibilityService::class)->assertVariant(
            tenantKey: 'tenant-1',
            themeKey: 'modern',
            variantKey: 'products-3',
            expectedScope: VariantDefinition::SCOPE_SECTION,
            expectedType: 'products',
        );

        $this->assertSame('products-3', $variant->key);
    }
}
