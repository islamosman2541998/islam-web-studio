<?php

namespace Tests\Feature;

use App\Models\MenuItem;
use App\Models\MenuLocation;
use App\Models\Page;
use App\Models\Project;
use App\Support\MenuResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MenuLinksTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['ar', 'مشروع'])]
    #[TestWith(['en', 'project'])]
    public function test_menus_stay_on_the_current_site_after_a_visit_on_another_host(string $locale, string $slug): void
    {
        Project::factory()->create(['status' => 'published', 'slug' => ['ar' => 'مشروع', 'en' => 'project']]);
        $page = Page::factory()->create(['status' => 'published', 'slug' => ['ar' => 'brief-ar', 'en' => 'brief-en']]);
        foreach (['navbar', 'mobile', 'footer'] as $location) {
            $menu = MenuLocation::factory()->create(['key' => $location]);
            MenuItem::factory()->for($menu)->create(['route_name' => 'contact']);
            MenuItem::factory()->for($menu)->create(['type' => 'page', 'page_id' => $page->id]);
            MenuItem::factory()->for($menu)->create(['type' => 'dynamic_group', 'dynamic_source' => 'projects', 'dynamic_mode' => 'rules']);
        }
        $this->get("http://mail.studio.test/{$locale}")->assertOk();

        $response = $this->get("https://studio.test/{$locale}");

        $response->assertDontSee('mail.studio.test');
        foreach (["/{$locale}/contact", "/{$locale}/brief-{$locale}", "/{$locale}/work", "/{$locale}/work/".rawurlencode($slug)] as $path) {
            $this->assertSame(3, substr_count($response->getContent(), 'href="'.$path.'"'), $path);
        }
    }

    public function test_old_cached_absolute_links_are_ignored_immediately_after_deployment(): void
    {
        app()->setLocale('ar');
        $menu = MenuLocation::factory()->create(['key' => 'navbar']);
        MenuItem::factory()->for($menu)->create(['route_name' => 'projects.index']);
        $version = Cache::memo()->get('studio.menu.version');
        Cache::put("studio.menu.{$version}.ar.navbar", [[
            'url' => 'http://mail.studio.test/ar/work', 'children' => [], 'visibility' => 'all',
        ]]);

        $this->assertSame('/ar/work', MenuResolver::forLocation('navbar')[0]['url']);
    }

    public function test_custom_links_keep_their_paths_and_external_destinations(): void
    {
        config(['app.url' => 'https://studio.test']);
        $menu = MenuLocation::factory()->create(['key' => 'footer']);
        $links = [
            '/ar/work?type=web#projects' => '/ar/work?type=web#projects',
            'http://mail.studio.test/en/contact?from=home#form' => '/en/contact?from=home#form',
            'https://mail.studio.test/ar' => '/ar',
            'https://mail.studio.test/webmail' => 'https://mail.studio.test/webmail',
            'https://studio.test/ar/services' => '/ar/services',
            'https://other.test/ar/work' => 'https://other.test/ar/work',
            'https://mail.studio.test.example/en/work' => 'https://mail.studio.test.example/en/work',
            'mailto:info@studio.test' => 'mailto:info@studio.test',
            'tel:+201234567890' => 'tel:+201234567890',
            '//other.test' => '#',
            '/\\other.test' => '#',
            "/\t/other.test" => '#',
            'javascript:alert(1)' => '#',
        ];
        foreach (array_keys($links) as $url) {
            MenuItem::factory()->for($menu)->create(['type' => 'external', 'url' => $url]);
        }

        $items = MenuResolver::forLocation('footer');

        $this->assertSame(array_values($links), array_column($items, 'url'));
    }
}
