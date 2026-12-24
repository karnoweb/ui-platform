<?php

declare(strict_types=1);

namespace KarnoWeb\TenantUi\Tests\Unit;

use Illuminate\Support\Facades\View;
use KarnoWeb\TenantUi\Definitions\VariantDefinition;
use KarnoWeb\TenantUi\Registries\VariantRegistry;
use KarnoWeb\TenantUi\Services\BladeRenderer;
use KarnoWeb\TenantUi\Tests\TestCase;

final class BladeRendererInheritanceTest extends TestCase
{
    public function test_child_theme_renders_parent_view_from_pattern(): void
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'tenant-ui-views-'.uniqid();
        mkdir($dir);
        file_put_contents(
            $dir.DIRECTORY_SEPARATOR.'core-lookbook.blade.php',
            'core-lookbook',
        );

        View::addNamespace('tenant-ui-inherit', $dir);
        config(['tenant-ui.inheritance.view_pattern' => 'tenant-ui-inherit::%s-%s']);

        app(VariantRegistry::class)->register(new VariantDefinition(
            key: 'lookbook-core',
            type: 'lookbook',
            scope: VariantDefinition::SCOPE_SECTION,
            label: 'Lookbook Core',
            themeKey: 'core',
        ));

        $html = app(BladeRenderer::class)->renderSections([
            'tenant' => 'tenant-1',
            'locale' => 'fa',
            'theme' => 'modern-grandchild',
            'page' => ['key' => 'home', 'type' => 'home'],
            'sections' => [
                [
                    'instance_key' => 'lb1',
                    'type' => 'lookbook',
                    'variant' => 'lookbook-core',
                    'config' => [],
                    'content' => [],
                ],
            ],
        ]);

        $this->assertSame('core-lookbook', (string) $html);
    }
}
