<?php

namespace Tests\Feature;

use App\Models\BotSourceSnapshot;
use App\Models\ConsultationLog;
use App\Models\TelegramLink;
use App\Services\ConsultationLogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BotPublicDeudaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['tupeji.bot_api_secret' => 'bot-secret-test']);
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return ['X-Bot-Secret' => 'bot-secret-test'];
    }

    public function test_deuda_endpoints_require_bot_secret(): void
    {
        $this->postJson('/api/bot/sync/deuda', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_bot_secret');

        $this->postJson('/api/bot/deuda/registrar-log', [])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_bot_secret');
    }

    public function test_deuda_snapshot_and_log_work_without_telegram_link(): void
    {
        $this->postJson('/api/bot/sync/deuda', [
            'telegram_user_id' => 987654321,
            'identificador' => '847EAY',
            'client_event_id' => 'deuda-event-1',
            'payload' => ['total' => '759', 'criterio' => 'PTA'],
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'deuda');

        $this->postJson('/api/bot/deuda/registrar-log', [
            'telegram_user_id' => 987654321,
            'username' => 'anonimo_tg',
            'identificador' => '847EAY',
            'estatus' => 'ok',
        ], $this->headers())
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $snapshot = BotSourceSnapshot::query()->where('client_event_id', 'deuda-event-1')->firstOrFail();
        $this->assertNull($snapshot->user_id);
        $this->assertSame(987654321, (int) $snapshot->telegram_user_id);
        $this->assertSame('deuda', $snapshot->source);
        $this->assertSame('847EAY', $snapshot->identificador);

        $log = ConsultationLog::query()->firstOrFail();
        $this->assertNull($log->user_id);
        $this->assertSame('anonimo_tg', $log->username);
        $this->assertSame('RUAT', $log->aplicacion);
        $this->assertSame('/deuda', $log->comando);
        $this->assertSame('ok', $log->estatus);

        $this->assertCount(1, ConsultationLogQuery::run('todos', 'hoy')['logs']);
        $this->assertCount(1, ConsultationLogQuery::run('anonimo_tg', 'hoy')['logs']);
    }

    public function test_deuda_snapshot_is_deduplicated_by_client_event_id(): void
    {
        $payload = [
            'telegram_user_id' => 987654321,
            'identificador' => '847EAY',
            'client_event_id' => 'deuda-event-dup',
            'payload' => ['total' => '759'],
        ];

        $this->postJson('/api/bot/sync/deuda', $payload, $this->headers())->assertOk();
        $this->postJson('/api/bot/sync/deuda', $payload, $this->headers())
            ->assertOk()
            ->assertJsonPath('result', 'duplicate');

        $this->assertSame(1, BotSourceSnapshot::query()->where('client_event_id', 'deuda-event-dup')->count());
    }

    public function test_deuda_log_defaults_username_to_publico_for_unlinked_user(): void
    {
        $this->postJson('/api/bot/deuda/registrar-log', [
            'telegram_user_id' => 111222333,
            'identificador' => '847EAY',
            'estatus' => 'empty',
        ], $this->headers())->assertOk();

        $this->assertSame('público', ConsultationLog::query()->firstOrFail()->username);
    }

    public function test_other_sync_endpoints_still_require_active_telegram_link(): void
    {
        $this->postJson('/api/bot/sync/ruat', [
            'telegram_user_id' => 987654321,
            'identificador' => '847EAY',
            'client_event_id' => 'ruat-event-1',
            'payload' => ['data' => []],
        ], $this->headers())
            ->assertForbidden()
            ->assertJsonPath('code', 'not_linked');

        $this->assertSame(0, TelegramLink::query()->count());
    }
}
