<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminThemeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_login_shows_favicon_brand_icon_and_theme_switch(): void
    {
        $response = $this->get('/login');
        $response->assertOk()
            ->assertSee('favicon_io/android-chrome-192x192.png', false)
            ->assertSee('class="brand-icon"', false)
            ->assertSee('data-theme-switch', false)
            ->assertSee('prefers-color-scheme: dark', false)
            ->assertSee('tupeji.admin.theme', false);
    }

    public function test_admin_navbar_shows_favicon_brand_icon_and_theme_switch(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        $this->actingAs($admin)->get('/admin/usuarios')
            ->assertOk()
            ->assertSee('class="brand-icon"', false)
            ->assertSee('data-theme-switch', false)
            ->assertSee('prefers-color-scheme: dark', false)
            ->assertSee('tupeji.admin.theme', false);
    }

    public function test_dark_theme_is_defined_in_admin_stylesheet(): void
    {
        $css = file_get_contents(public_path('css/admin.css'));
        $js = file_get_contents(public_path('js/admin.js'));

        $this->assertStringContainsString('html[data-theme="dark"]', $css);
        $this->assertStringContainsString('prefers-color-scheme: dark', $js);
        $this->assertStringContainsString('localStorage.setItem(THEME_KEY, next)', $js);
    }
}
