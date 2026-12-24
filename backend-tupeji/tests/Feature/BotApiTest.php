<?php

namespace Tests\Feature;

use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BotApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config(['tupeji.bot_api_secret' => 'bot-secret-test']);
    }

    public function test_bot_secret_is_required(): void
    {
        $this->getJson('/api/bot/auth/status?telegram_user_id=123')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_bot_secret');
    }

    public function test_bot_can_link_approved_user_and_search_paginated(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 555,
            'chat_id' => 555,
            'telegram_username' => 'jperez_tg',
            'username' => 'jperez',
            'password' => 'Policia123',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('linked', true)
            ->assertJsonPath('user.username', 'jperez');

        $this->assertDatabaseHas('telegram_links', [
            'telegram_user_id' => 555,
            'user_id' => User::query()->where('username', 'jperez')->value('id'),
            'status' => 'active',
        ]);

        $this->postJson('/api/bot/vehiculos/buscar', [
            'telegram_user_id' => 555,
            'query' => 'maria',
            'page' => 1,
            'per_page' => 2,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('total', 4)
            ->assertJsonPath('meta.page', 1)
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonCount(2, 'data');

        $this->postJson('/api/bot/vehiculos/buscar', [
            'telegram_user_id' => 555,
            'query' => 'maria',
            'page' => 2,
            'per_page' => 2,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('meta.page', 2)
            ->assertJsonCount(2, 'data');
    }

    public function test_bot_rejects_non_approved_or_bad_credentials(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 777,
            'username' => 'mlopez',
            'password' => 'Policia123',
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'not_approved');

        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 777,
            'username' => 'jperez',
            'password' => 'mala',
        ], $headers)
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_unlinked_user_cannot_search(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $this->postJson('/api/bot/vehiculos/buscar', [
            'telegram_user_id' => 999,
            'query' => 'toyota',
        ], $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'not_linked');
    }

    public function test_bot_status_and_unlink(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];
        $user = User::query()->where('username', 'jperez')->firstOrFail();

        TelegramLink::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 321,
            'chat_id' => 321,
            'status' => 'active',
            'linked_at' => now(),
        ]);

        $this->getJson('/api/bot/auth/status?telegram_user_id=321', $headers)
            ->assertOk()
            ->assertJsonPath('linked', true)
            ->assertJsonPath('approved', true)
            ->assertJsonPath('user.username', 'jperez');

        $this->postJson('/api/bot/auth/unlink', ['telegram_user_id' => 321], $headers)
            ->assertOk()
            ->assertJsonPath('linked', false);

        $this->getJson('/api/bot/auth/status?telegram_user_id=321', $headers)
            ->assertOk()
            ->assertJsonPath('linked', false);
    }
}
