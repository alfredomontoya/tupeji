<?php

namespace Tests\Feature;

use App\Models\TelegramLink;
use App\Models\User;
use App\Models\Vehicle;
use App\RuatVehicleClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class BotRuatSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config(['tupeji.bot_api_secret' => 'bot-secret-test']);

        $user = User::query()->where('username', 'jperez')->firstOrFail();

        TelegramLink::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 555,
            'chat_id' => 555,
            'status' => 'active',
            'linked_at' => now(),
        ]);
    }

    public function test_plate_lookup_queries_ruat_and_saves_vehicle_then_updates_it(): void
    {
        $data = $this->ruatData();

        $this->mock(RuatVehicleClient::class, function (MockInterface $mock) use ($data): void {
            $mock->shouldReceive('search')
                ->twice()
                ->andReturn(
                    $this->ruatSuccess($data),
                    $this->ruatSuccess([...$data, 'marca' => 'SUZUKI ACTUALIZADA']),
                );
        });

        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $this->postJson('/api/bot/vehiculos/consultar', [
            'telegram_user_id' => 555,
            'identificador' => '999zzz',
            'tipo' => 'PTA',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'ruat')
            ->assertJsonPath('created', true)
            ->assertJsonPath('data.0.placa', '999ZZZ')
            ->assertJsonPath('data.0.marca', 'SUZUKI');

        $this->assertDatabaseHas('vehicles', [
            'placa' => '999ZZZ',
            'nro_poliza' => '99999999',
            'marca' => 'SUZUKI',
        ]);

        $this->postJson('/api/bot/vehiculos/consultar', [
            'telegram_user_id' => 555,
            'identificador' => '999ZZZ',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('updated', true)
            ->assertJsonPath('data.0.marca', 'SUZUKI ACTUALIZADA');

        $this->assertSame(1, Vehicle::query()->where('placa', '999ZZZ')->count());
        $this->assertDatabaseHas('vehicles', [
            'placa' => '999ZZZ',
            'marca' => 'SUZUKI ACTUALIZADA',
        ]);
    }

    public function test_ruat_command_also_saves_vehicle(): void
    {
        $this->mock(RuatVehicleClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andReturn($this->ruatSuccess($this->ruatData()));
        });

        $this->postJson('/api/bot/ruat/buscar', [
            'telegram_user_id' => 555,
            'identificador' => '999ZZZ',
            'tipo' => 'PTA',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('created', true)
            ->assertJsonPath('vehicle.placa', '999ZZZ');

        $this->assertDatabaseHas('vehicles', ['placa' => '999ZZZ']);
    }

    public function test_plate_lookup_returns_error_when_ruat_is_unavailable(): void
    {
        $this->mock(RuatVehicleClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andReturn([
                    'ok' => false,
                    'code' => 'session_expired',
                    'message' => 'Renovar cookie de sesion RUAT',
                ]);
            $mock->shouldReceive('renewSession')
                ->once()
                ->andReturn([
                    'ok' => false,
                    'code' => 'login_failed',
                    'message' => 'No se pudo renovar la sesion',
                ]);
        });

        $this->postJson('/api/bot/vehiculos/consultar', [
            'telegram_user_id' => 555,
            'identificador' => '999ZZZ',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertStatus(401)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('code', 'login_failed');

        $this->assertDatabaseMissing('vehicles', ['placa' => '999ZZZ']);
    }

    /** @return array<string, string> */
    private function ruatData(): array
    {
        return [
            'placa' => '999ZZZ',
            'nro_poliza' => '99999999',
            'clase' => 'VAGONETA',
            'marca' => 'SUZUKI',
            'tipo' => 'SIDEKICK',
            'anio' => '1994',
            'modelo' => '1994',
            'numero_motor' => 'G16R167772',
            'numero_chasis' => '2S3TE02V2R6411297',
            'color' => 'GUINDO',
            'propietario_ci' => 'CI 3268561 SC',
            'propietario_nombre' => 'HENRRIED ALVINA MORO ARTEAGA',
            'observaciones' => 'Sin observaciones',
        ];
    }

    /**
     * @param  array<string, string>  $data
     * @return array<string, mixed>
     */
    private function ruatSuccess(array $data): array
    {
        return [
            'ok' => true,
            'code' => null,
            'message' => 'Busqueda realizada',
            'data' => $data,
            'campos' => ['PTA' => $data['placa'] ?? '999ZZZ'],
        ];
    }
}
