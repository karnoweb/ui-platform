<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Unit;

use KarnoWeb\TenantUi\Definitions\ThemeDefinition;
use KarnoWeb\TenantUi\Exceptions\TenantUiException;
use KarnoWeb\TenantUi\Registries\ThemeRegistry;
use KarnoWeb\TenantUi\Services\ThemeLineageService;
use KarnoWeb\TenantUi\Tests\TestCase;

final class ThemeLineageServiceTest extends TestCase
{
    public function test_lineage_walks_child_to_root(): void
    {
        $lineage = app(ThemeLineageService::class);

        $this->assertSame(
            ['modern-grandchild', 'modern-child', 'core'],
            $lineage->lineage('modern-grandchild'),
        );

        $this->assertSame(
            ['core', 'modern-child', 'modern-grandchild'],
            $lineage->lineageFromRoot('modern-grandchild'),
        );

        $this->assertSame(
            ['modern-child', 'core'],
            $lineage->ancestors('modern-grandchild'),
        );
    }

    public function test_theme_without_parent_is_its_own_lineage(): void
    {
        $this->assertSame(
            ['modern'],
            app(ThemeLineageService::class)->lineage('modern'),
        );
    }

    public function test_effective_capabilities_merge_from_root(): void
    {
        $caps = app(ThemeLineageService::class)
            ->effectiveCapabilities('modern-grandchild');

        $this->assertContains('storefront', $caps);
        $this->assertContains('modern-child', $caps);
        $this->assertContains('modern-grandchild', $caps);
    }

    public function test_unknown_parent_throws(): void
    {
        $themes = new ThemeRegistry;
        $themes->register(new ThemeDefinition(
            key: 'orphan',
            label: 'Orphan',
            layout: 'full-width',
            parent: 'missing',
        ));

        $this->expectException(TenantUiException::class);

        (new ThemeLineageService($themes))->lineage('orphan');
    }

    public function test_cycle_throws(): void
    {
        $themes = new ThemeRegistry;
        $themes->register(new ThemeDefinition(
            key: 'a',
            label: 'A',
            layout: 'full-width',
            parent: 'b',
        ));
        $themes->register(new ThemeDefinition(
            key: 'b',
            label: 'B',
            layout: 'full-width',
            parent: 'a',
        ));

        $this->expectException(TenantUiException::class);

        (new ThemeLineageService($themes))->assertAcyclic();
    }

    public function test_max_depth_throws(): void
    {
        config(['tenant-ui.inheritance.max_depth' => 1]);

        $this->expectException(TenantUiException::class);

        app(ThemeLineageService::class)->assertMaxDepth();
    }

    public function test_disabled_inheritance_returns_self_only(): void
    {
        config(['tenant-ui.inheritance.enabled' => false]);

        $this->assertSame(
            ['modern-grandchild'],
            app(ThemeLineageService::class)->lineage('modern-grandchild'),
        );
    }
}
