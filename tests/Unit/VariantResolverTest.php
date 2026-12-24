<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Unit;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\VariantResolver;
use KarnoWeb\TenantUi\Tests\TestCase;

final class VariantResolverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $variants = app(VariantRegistry::class);

        $variants->register(new VariantDefinition(
            key: 'lookbook-core',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Core',
            themeKey: 'core',
        ));

        $variants->register(new VariantDefinition(
            key: 'lookbook-child',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Child',
            themeKey: 'modern-child',
        ));

        $variants->register(new VariantDefinition(
            key: 'footer-core',
            type: 'footer',
            scope: VariantDefinition::SCOPE_GLOBAL,
            label: 'Footer Core',
            themeKey: 'core',
        ));

        $variants->register(new VariantDefinition(
            key: 'header-grandchild',
            type: 'header',
            scope: VariantDefinition::SCOPE_GLOBAL,
            label: 'Header Grandchild',
            themeKey: 'modern-grandchild',
        ));
    }

    public function test_child_without_override_resolves_parent_variant(): void
    {
        $resolved = app(VariantResolver::class)->resolveForTheme(
            'tenant-1',
            'modern-grandchild',
            VariantDefinition::SCOPE_SECTION,
            'lookbook',
        );

        $this->assertNotNull($resolved);
        $this->assertSame('lookbook-child', $resolved->key);
    }

    public function test_grandchild_header_override_keeps_parent_footer(): void
    {
        $resolver = app(VariantResolver::class);

        $header = $resolver->resolveForTheme(
            'tenant-1',
            'modern-grandchild',
            VariantDefinition::SCOPE_GLOBAL,
            'header',
        );

        $footer = $resolver->resolveForTheme(
            'tenant-1',
            'modern-grandchild',
            VariantDefinition::SCOPE_GLOBAL,
            'footer',
        );

        $this->assertSame('header-grandchild', $header?->key);
        $this->assertSame('footer-core', $footer?->key);
    }

    public function test_priority_selects_higher_meta_priority(): void
    {
        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'lookbook-child-02',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Child 02',
            meta: ['priority' => 10],
            themeKey: 'modern-child',
        ));

        $resolved = app(VariantResolver::class)->resolveForTheme(
            'tenant-1',
            'modern-child',
            VariantDefinition::SCOPE_SECTION,
            'lookbook',
        );

        $this->assertSame('lookbook-child-02', $resolved?->key);
    }
}
