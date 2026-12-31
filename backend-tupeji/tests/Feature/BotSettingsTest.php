<?php

namespace Tests\Feature;

use App\Models\BotSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BotSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN_1 = '123456789:TEST_TOKEN_AAAAAAAAAAAAAAAAAAAAAAAAAAAA';

    private const TOKEN_2 = '987654321:TEST_TOKEN_BBBBBBBBBBBBBBBBBBBBBBBBBB';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config(['tupeji.bot_api_secret' => 'bot-secret-test']);
    }

    /** @return array<string, string> */
    private function botHeaders(): array
    {
        return ['X-Bot-Secret' => 'bot-secret-test'];
    }

    private function loginAdmin(): void
    {
        $this->post('/login', ['username' => 'amontoya', 'password' => '123456789'])
            ->assertRedirect('/admin/usuarios');
    }

    public function test_token_and_heartbeat_endpoints_require_bot_secret(): void
    {
        $this->getJson('/api/bot/config/token')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_bot_secret');

        $this->postJson('/api/bot/config/heartbeat', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_bot_secret');
    }

    public function test_admin_can_save_update_and_remove_encrypted_bot_token(): void
    {
        Http::fake([
            'api.telegram.org/bot*' => Http::response([
                'ok' => true,
                'result' => ['id' => 123456789, 'is_bot' => true, 'username' => 'tupeji_bot'],
            ]),
        ]);

        $this->loginAdmin();
        $this->get('/admin/bot')->assertOk()->assertSee('Token del bot');

        $this->post('/admin/bot', ['bot_token' => 'token-invalido'])
            ->assertSessionHasErrors('bot_token');

        $this->post('/admin/bot', ['bot_token' => self::TOKEN_1])
            ->assertRedirect('/admin/bot');

        $raw = DB::table('bot_settings')->where('key', 'bot_token')->firstOrFail();
        $this->assertNotSame(self::TOKEN_1, $raw->value);
        $this->assertSame(self::TOKEN_1, BotSetting::getValue('bot_token'));
        $this->assertSame('tupeji_bot', BotSetting::getValue('bot_username'));

        $this->getJson('/api/bot/config/token', $this->botHeaders())
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('bot_token', self::TOKEN_1)
            ->assertJsonPath('source', 'database')
            ->assertJsonPath('bot_username', 'tupeji_bot');

        $this->post('/admin/bot', ['bot_token' => self::TOKEN_2])
            ->assertRedirect('/admin/bot');

        $this->getJson('/api/bot/config/token', $this->botHeaders())
            ->assertOk()
            ->assertJsonPath('bot_token', self::TOKEN_2)
            ->assertJsonPath('source', 'database');

        $this->delete('/admin/bot')->assertRedirect('/admin/bot');

        $this->getJson('/api/bot/config/token', $this->botHeaders())
            ->assertOk()
            ->assertJsonPath('bot_token', null)
            ->assertJsonPath('source', 'env');
        $this->assertSame(0, BotSetting::query()->whereIn('key', ['bot_token', 'bot_username'])->count());
    }

    public function test_telegram_rejection_does_not_store_invalid_token(): void
    {
        Http::fake([
            'api.telegram.org/bot*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401),
        ]);

        $this->loginAdmin();
        $this->post('/admin/bot', ['bot_token' => self::TOKEN_1])
            ->assertSessionHasErrors('bot_token');

        $this->assertSame(0, BotSetting::query()->where('key', 'bot_token')->count());
    }

    public function test_bot_heartbeat_is_visible_in_admin_panel(): void
    {
        $this->postJson('/api/bot/config/heartbeat', [
            'username' => 'tupeji_bot',
            'token_source' => 'database',
            'mode' => 'polling',
        ], $this->botHeaders())->assertOk()->assertJsonPath('status', 'ok');

        $this->loginAdmin();
        $this->get('/admin/bot')
            ->assertOk()
            ->assertSee('@tupeji_bot')
            ->assertSee('En línea')
            ->assertSee('database');
    }

    public function test_web_panel_bot_settings_require_admin_session(): void
    {
        $this->get('/admin/bot')->assertRedirect('/login');
        $this->post('/admin/bot', ['bot_token' => self::TOKEN_1])->assertRedirect('/login');
        $this->delete('/admin/bot')->assertRedirect('/login');
    }
}
