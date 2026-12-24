<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Feature;

use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Exceptions\GlobalPublishImpactException;
use KarnoWeb\TenantUi\Models\TenantUiConfig;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\CompatibilityService;
use KarnoWeb\TenantUi\Services\TenantUiDraftService;
use KarnoWeb\TenantUi\Tests\TestCase;

final class GlobalPublishInheritanceTest extends TestCase
{
    private string $tenant = 'tenant-inherit';

    protected function setUp(): void
    {
        parent::setUp();

        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'products-core',
            type: 'products',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Products Core',
            themeKey: 'core',
        ));

        TenantUiConfig::query()->create([
            'tenant_key' => $this->tenant,
            'theme_key' => 'core',
            'draft_revision' => 1,
        ]);

        $this->tenantUi($this->tenant)->global()->publish();
    }

    public function test_published_ancestor_variant_stays_valid_on_child_without_override(): void
    {
        $this->publishProductsPage('products-core');

        app(TenantUiDraftService::class)->save(
            tenantKey: $this->tenant,
            themeKey: 'modern-grandchild',
            presetKey: null,
            overrides: [],
            expectedRevision: 1,
        );

        $version = $this->tenantUi($this->tenant)->global()->publish();

        $this->assertSame('modern-grandchild', $version->payload['theme']);

        $variant = app(CompatibilityService::class)->assertVariant(
            tenantKey: $this->tenant,
            themeKey: 'modern-grandchild',
            variantKey: 'products-core',
            expectedScope: VariantDefinition::SCOPE_SECTION,
            expectedType: 'products',
            pageType: 'home',
        );

        $this->assertSame('products-core', $variant->key);
    }

    public function test_global_publish_reports_suggested_remap_when_child_overrides(): void
    {
        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'products-grandchild',
            type: 'products',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Products Grandchild',
            themeKey: 'modern-grandchild',
        ));

        $this->publishProductsPage('products-core');

        app(TenantUiDraftService::class)->save(
            tenantKey: $this->tenant,
            themeKey: 'modern-grandchild',
            presetKey: null,
            overrides: [],
            expectedRevision: 1,
        );

        try {
            $this->tenantUi($this->tenant)->global()->publish();
            $this->fail('Expected GlobalPublishImpactException');
        } catch (GlobalPublishImpactException $exception) {
            $this->assertNotEmpty($exception->pages);
            $this->assertSame(
                'products-grandchild',
                $exception->pages[0]['suggestions'][0]['suggested_variant'] ?? null,
            );
        }
    }

    private function publishProductsPage(string $variantKey): void
    {
        $pages = $this->tenantUi($this->tenant)->pages();
        $page = $pages->createPage('home', 'home');

        $pages->upsertPageTranslation(
            $page->id,
            'fa',
            ['title' => 'Home', 'slug' => 'home-inherit'],
            $page->draft_revision,
        );

        $page = $page->fresh();

        $pages->addSection(
            $page->id,
            'products',
            $variantKey,
            [],
            $page->draft_revision,
        );

        $this->tenantUi($this->tenant)->pages()->publish($page->id);
    }
}
