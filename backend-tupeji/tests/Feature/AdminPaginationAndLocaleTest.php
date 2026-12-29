<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPaginationAndLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_application_locale_is_spanish(): void
    {
        $this->assertSame('es', config('app.locale'));
        $this->assertSame('es', config('app.fallback_locale'));
        $this->assertSame('Anterior', __('pagination.previous'));
        $this->assertSame('Siguiente', __('pagination.next'));
    }

    public function test_admin_user_listing_defaults_to_ten_items_and_is_configurable(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        $default = $this->actingAs($admin)->get('/admin/usuarios');
        $default->assertOk()
            ->assertViewHas('perPage', 10)
            ->assertSee('Anterior')
            ->assertSee('Siguiente')
            ->assertDontSee('Previous')
            ->assertDontSee('Next &raquo;', false);
        $this->assertSame(10, $default->viewData('users')->perPage());

        $configured = $this->actingAs($admin)->get('/admin/usuarios?per_page=20');
        $configured->assertOk()->assertViewHas('perPage', 20);
        $this->assertSame(20, $configured->viewData('users')->perPage());

        $invalid = $this->actingAs($admin)->get('/admin/usuarios?per_page=999');
        $invalid->assertOk()->assertViewHas('perPage', 10);
        $this->assertSame(10, $invalid->viewData('users')->perPage());
    }

    public function test_pagination_links_keep_query_string(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        $response = $this->actingAs($admin)->get('/admin/usuarios?per_page=10');
        $response->assertOk();

        $nextUrl = $response->viewData('users')->nextPageUrl();
        $this->assertNotNull($nextUrl);
        $this->assertStringContainsString('per_page=10', $nextUrl);
    }

    public function test_admin_search_forms_enable_auto_search(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        foreach (['/admin/usuarios', '/admin/vehiculos', '/admin/deudas', '/admin/bitacora'] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('data-auto-search', false)
                ->assertSee('data-auto-submit', false)
                ->assertSee('data-listing-region', false);
        }
    }

    public function test_search_timing_is_configurable(): void
    {
        $this->assertSame(350, config('tupeji.search_debounce_ms'));
        $this->assertSame(400, config('tupeji.search_min_interval_ms'));

        $admin = User::query()->where('username', 'amontoya')->firstOrFail();
        $this->actingAs($admin)->get('/admin/usuarios')
            ->assertOk()
            ->assertSee('data-search-delay="350"', false)
            ->assertSee('data-search-min-interval="400"', false);
    }

    public function test_ajax_requests_return_only_the_listing_partial(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        foreach (['/admin/usuarios', '/admin/vehiculos', '/admin/deudas', '/admin/bitacora'] as $url) {
            $full = $this->actingAs($admin)->get($url);
            $full->assertOk()
                ->assertSee('page-title', false)
                ->assertSee('data-auto-search', false);

            $partial = $this->actingAs($admin)->get($url, ['X-Requested-With' => 'XMLHttpRequest']);
            $partial->assertOk()
                ->assertSee('responsive-table', false)
                ->assertDontSee('page-title', false)
                ->assertDontSee('data-auto-search', false)
                ->assertDontSee('data-listing-region', false)
                ->assertDontSee('<nav class="admin-nav"', false);
        }
    }

    public function test_ajax_pagination_returns_partial_with_spanish_controls(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        $response = $this->actingAs($admin)->get('/admin/usuarios?page=2&per_page=10', [
            'X-Requested-With' => 'XMLHttpRequest',
        ]);

        $response->assertOk()
            ->assertSee('Siguiente')
            ->assertSee('Anterior')
            ->assertDontSee('page-header', false)
            ->assertDontSee('data-auto-search', false);
        $this->assertSame(2, $response->viewData('users')->currentPage());
    }

    public function test_favicon_icons_are_linked_on_login_and_admin_pages(): void
    {
        $icons = [
            'favicon_io/favicon.ico',
            'favicon_io/favicon-16x16.png',
            'favicon_io/favicon-32x32.png',
            'favicon_io/android-chrome-192x192.png',
            'favicon_io/android-chrome-512x512.png',
            'favicon_io/apple-touch-icon.png',
            'favicon_io/site.webmanifest',
        ];

        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        foreach (['/login', '/admin/usuarios'] as $url) {
            $response = $url === '/login' ? $this->get($url) : $this->actingAs($admin)->get($url);
            $response->assertOk();

            foreach ($icons as $icon) {
                $response->assertSee($icon, false);
            }
        }

        $manifest = json_decode(file_get_contents(public_path('favicon_io/site.webmanifest')), true);
        $this->assertSame('Tupeji', $manifest['name']);
        $this->assertSame('Tupeji', $manifest['short_name']);
        $this->assertSame('#20283b', $manifest['theme_color']);
        $this->assertSame('#ffffff', $manifest['background_color']);
        $this->assertSame('android-chrome-192x192.png', $manifest['icons'][0]['src']);
        $this->assertSame('android-chrome-512x512.png', $manifest['icons'][1]['src']);
    }
}
