<?php

namespace Tests\Feature;

use App\Models\DiproveRecord;
use App\Models\TelegramLink;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\BsisaSyncService;
use App\Services\DiproveSyncService;
use App\Services\RuatVehicleSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class BotPlateLookupFlowTest extends TestCase
{
    use RefreshDatabase;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config(['tupeji.bot_api_secret' => 'bot-secret-test']);

        $user = User::query()->where('username', 'jperez')->firstOrFail();
        $this->userId = (int) $user->id;

        TelegramLink::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 558,
            'chat_id' => 558,
            'status' => 'active',
            'linked_at' => now(),
        ]);
    }

    public function test_plate_lookup_queries_ruat_and_bsisa_and_persists_the_audit(): void
    {
        $vehicle = Vehicle::factory()->create([
            'placa' => '5381IYD',
            'marca' => 'TOYOTA',
            'modelo' => 'COROLLA',
            'propietario_nombre' => 'LAUREN',
        ]);

        $this->mock(RuatVehicleSyncService::class, function (MockInterface $mock) use ($vehicle): void {
            $mock->shouldReceive('consultar')
                ->once()
                ->with('5381IYD', 'PTA')
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => 'RUAT OK',
                    'data' => ['placa' => '5381IYD'],
                    'campos' => ['placa' => '5381IYD'],
                    'vehicle' => $vehicle,
                    'created' => true,
                    'updated' => false,
                ]);
        });

        $this->mock(BsisaSyncService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('consultar')
                ->once()
                ->with(558, $this->userId, '5381IYD', 'todos', 'Placa')
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'query_id' => 91,
                    'total' => 1,
                    'data' => [[
                        'row_token' => '11',
                        'placa' => '5381IYD',
                        'barcode' => '06802411610 2',
                        'lugar_registro' => 'SANTA CRUZ',
                        'fecha_registro' => '19/02/2021',
                    ]],
                ]);
        });

        $this->mock(DiproveSyncService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('consultar')
                ->once()
                ->with(558, $this->userId, '5381IYD')
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => 'Consulta DIPROVE guardada',
                    'lookup_id' => 91,
                    'record' => new DiproveRecord([
                        'placa' => '5381IYD',
                        'clase' => 'AUTO',
                        'marca' => 'TOYOTA',
                        'chasis_vin' => '3N1GCAD21ZV000281',
                        'motor' => 'ABC123',
                    ]),
                    'fetched_at' => null,
                ]);
        });

        $this->postJson('/api/bot/placas/consulta', [
            'telegram_user_id' => 558,
            'identificador' => '5381IYD',
            'tipo' => 'PTA',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'plate_lookup')
            ->assertJsonPath('ruat.ok', true)
            ->assertJsonPath('ruat.vehicle.placa', '5381IYD')
            ->assertJsonPath('bsisa.ok', true)
            ->assertJsonPath('bsisa.total', 1)
            ->assertJsonPath('bsisa.data.0.placa', '5381IYD')
            ->assertJsonPath('diprove.ok', true)
            ->assertJsonPath('diprove.record.placa', '5381IYD');

        $this->assertDatabaseHas('bot_plate_lookups', [
            'user_id' => $this->userId,
            'telegram_user_id' => 558,
            'identificador' => '5381IYD',
            'tipo' => 'PTA',
            'ruat_status' => 'ok',
            'ruat_vehicle_id' => $vehicle->id,
            'bsisa_status' => 'ok',
            'bsisa_query_id' => 91,
            'bsisa_total' => 1,
            'diprove_status' => 'ok',
            'diprove_lookup_id' => 91,
            'diprove_total' => 1,
        ]);
    }

    public function test_plate_lookup_persists_partial_failure(): void
    {
        $this->mock(RuatVehicleSyncService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('consultar')
                ->once()
                ->andReturn([
                    'ok' => false,
                    'code' => 'login_failed',
                    'message' => 'No se pudo ingresar a RUAT',
                ]);
        });

        $this->mock(BsisaSyncService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('consultar')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'query_id' => 92,
                    'total' => 0,
                    'data' => [],
                ]);
        });

        $this->mock(DiproveSyncService::class, function (MockInterface $mock): void {
            $mock->shouldReceive('consultar')
                ->once()
                ->with(558, $this->userId, '847EAY')
                ->andReturn([
                    'ok' => false,
                    'code' => 'diprove_no_results',
                    'message' => 'No se encontraron registros DIPROVE para 847EAY.',
                    'lookup_id' => 92,
                    'record' => null,
                    'fetched_at' => null,
                ]);
        });

        $this->postJson('/api/bot/placas/consulta', [
            'telegram_user_id' => 558,
            'identificador' => '847EAY',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('ruat.ok', false)
            ->assertJsonPath('ruat.code', 'login_failed')
            ->assertJsonPath('bsisa.ok', true)
            ->assertJsonPath('bsisa.total', 0)
            ->assertJsonPath('diprove.ok', false)
            ->assertJsonPath('diprove.code', 'diprove_no_results');

        $this->assertDatabaseHas('bot_plate_lookups', [
            'identificador' => '847EAY',
            'ruat_status' => 'error',
            'ruat_error_code' => 'login_failed',
            'bsisa_status' => 'ok',
            'bsisa_query_id' => 92,
            'bsisa_total' => 0,
            'diprove_status' => 'error',
            'diprove_error_code' => 'diprove_no_results',
            'diprove_lookup_id' => 92,
        ]);
    }

    public function test_plate_lookup_requires_an_approved_telegram_link(): void
    {
        $this->postJson('/api/bot/placas/consulta', [
            'telegram_user_id' => 999,
            'identificador' => '5381IYD',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertForbidden()
            ->assertJsonPath('code', 'not_linked');

        $this->assertDatabaseCount('bot_plate_lookups', 0);
    }

    public function test_bot_can_register_a_consultation_log_for_an_approved_user(): void
    {
        $this->postJson('/api/bot/consultas/registrar', [
            'telegram_user_id' => 558,
            'identificador' => '847eay',
            'tipo' => 'PTA',
            'duration_ms' => 432,
            'resultados' => [
                'ruat' => ['status' => 'ok', 'total' => 1],
                'bsisa' => ['status' => 'ok', 'record_id' => 10, 'total' => 2],
                'diprove' => ['status' => 'empty', 'code' => 'diprove_no_results', 'total' => 0],
            ],
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->assertDatabaseHas('bot_plate_lookups', [
            'user_id' => $this->userId,
            'telegram_user_id' => 558,
            'identificador' => '847EAY',
            'tipo' => 'PTA',
            'ruat_status' => 'ok',
            'ruat_total' => 1,
            'bsisa_status' => 'ok',
            'bsisa_query_id' => 10,
            'bsisa_total' => 2,
            'diprove_status' => 'empty',
            'diprove_error_code' => 'diprove_no_results',
            'diprove_total' => 0,
            'duration_ms' => 432,
        ]);
    }

    public function test_register_consultation_requires_an_approved_telegram_link(): void
    {
        $this->postJson('/api/bot/consultas/registrar', [
            'telegram_user_id' => 999,
            'identificador' => '847EAY',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertForbidden()
            ->assertJsonPath('code', 'not_linked');

        $this->assertDatabaseCount('bot_plate_lookups', 0);
    }
}
