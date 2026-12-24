<?php

namespace Tests\Feature;

use App\Models\BotSourceSnapshot;
use App\Models\BsisaConsumption;
use App\Models\BsisaConsumptionQuery;
use App\Models\DiproveRecord;
use App\Models\TelegramLink;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BotCacheSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config(['tupeji.bot_api_secret' => 'bot-secret-test']);

        /** @var User $user */
        $user = User::query()->where('username', 'jperez')->firstOrFail();

        TelegramLink::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 556,
            'chat_id' => 556,
            'status' => 'active',
            'linked_at' => now(),
        ]);
    }

    public function test_cache_endpoints_report_fresh_vehicle_and_diprove_snapshots(): void
    {
        $vehicle = Vehicle::query()->create([
            'placa' => 'CAC001',
            'nro_poliza' => 'POL-1',
            'clase' => 'AUTO',
            'marca' => 'TOYOTA',
            'propietario_ci' => '',
            'propietario_nombre' => '',
            'modelo' => '',
            'anio' => 0,
            'color' => '',
        ]);

        DiproveRecord::query()->create([
            'placa' => 'CAC001',
            'marca' => 'TOYOTA',
            'clase' => 'AUTO',
            'fetched_at' => now(),
        ]);

        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $this->postJson('/api/bot/cache/ruat', [
            'telegram_user_id' => 556,
            'identificador' => 'CAC001',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('source', 'ruat')
            ->assertJsonPath('hit', true)
            ->assertJsonPath('fresh', true)
            ->assertJsonPath('vehicle.placa', 'CAC001');

        $this->postJson('/api/bot/cache/diprove', [
            'telegram_user_id' => 556,
            'identificador' => 'CAC001',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('source', 'diprove')
            ->assertJsonPath('hit', true)
            ->assertJsonPath('fresh', true)
            ->assertJsonPath('record.marca', 'TOYOTA');
    }

    public function test_cache_consumo_returns_fresh_rows_for_the_requested_range(): void
    {
        /** @var User $user */
        $user = User::query()->where('username', 'jperez')->firstOrFail();

        $query = BsisaConsumptionQuery::factory()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 556,
            'query' => 'CON001',
            'tipo_identificador' => 'placa',
            'modalidad' => 'rango',
            'fecha_desde' => '2026-10-01',
            'fecha_hasta' => '2026-10-31',
            'total' => 1,
            'status' => 'ok',
        ]);

        BsisaConsumption::query()->create([
            'bsisa_consumption_query_id' => $query->id,
            'position' => 0,
            'eeess' => 'EESS TEST',
            'producto' => 'DIESEL',
            'monto_bs' => '125.50',
            'placa' => 'CON001',
        ]);

        $this->postJson('/api/bot/cache/consumo', [
            'telegram_user_id' => 556,
            'identificador' => 'CON001',
            'tipo_identificador' => 'placa',
            'modalidad' => 'rango',
            'fecha_desde' => '01/10/2026',
            'fecha_hasta' => '31/10/2026',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('source', 'bsisa_consumo')
            ->assertJsonPath('hit', true)
            ->assertJsonPath('fresh', true)
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.eeess', 'EESS TEST');
    }

    public function test_sync_is_idempotent_by_client_event_id(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];
        $body = [
            'telegram_user_id' => 556,
            'identificador' => 'SYN001',
            'client_event_id' => 'evt-sync-001',
            'fetched_at' => now()->toISOString(),
            'payload' => [
                'data' => [
                    'placa' => 'SYN001',
                    'nro_poliza' => 'POL-SYN',
                    'clase' => 'AUTO',
                    'marca' => 'FORD',
                ],
            ],
        ];

        $this->postJson('/api/bot/sync/ruat', $body, $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'ruat')
            ->assertJsonPath('result', 'created');

        $this->postJson('/api/bot/sync/ruat', $body, $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('result', 'duplicate');

        $this->assertDatabaseCount('bot_source_snapshots', 1);
        $this->assertDatabaseHas('bot_source_snapshots', [
            'client_event_id' => 'evt-sync-001',
            'source' => 'ruat',
            'identificador' => 'SYN001',
        ]);
        $this->assertDatabaseHas('vehicles', ['placa' => 'SYN001', 'marca' => 'FORD']);
        $this->assertSame(1, BotSourceSnapshot::query()->count());
    }

    public function test_deuda_sync_saves_snapshot_without_touching_vehicles(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];
        $body = [
            'telegram_user_id' => 556,
            'identificador' => 'DEU123',
            'client_event_id' => 'evt-deuda-001',
            'fetched_at' => now()->toISOString(),
            'payload' => [
                'criterio' => 'PANT',
                'identificador' => 'DEU123',
                'vehiculo' => ['Placa PTA' => '847EAY', 'Póliza' => '18378095'],
                'deudas' => [['gestion' => '2025', 'importe_final' => '243']],
                'total' => '759',
                'notas' => ['LAM 1923'],
            ],
        ];

        $this->postJson('/api/bot/sync/deuda', $body, $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'deuda')
            ->assertJsonPath('result', 'updated');

        $this->postJson('/api/bot/sync/deuda', $body, $headers)
            ->assertOk()
            ->assertJsonPath('result', 'duplicate');

        $this->assertDatabaseHas('bot_source_snapshots', [
            'client_event_id' => 'evt-deuda-001',
            'source' => 'deuda',
            'identificador' => 'DEU123',
        ]);
        $this->assertDatabaseMissing('vehicles', ['placa' => 'DEU123']);
    }
}
