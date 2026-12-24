<?php

namespace Tests\Feature;

use App\DiproveClient;
use App\Models\User;
use App\Services\DiproveSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class BotDiproveFlowTest extends TestCase
{
    use RefreshDatabase;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        $user = User::query()->where('username', 'jperez')->firstOrFail();
        $this->userId = (int) $user->id;
    }

    public function test_diprove_lookup_persists_structured_record(): void
    {
        $this->mock(DiproveClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->with('1443IZC')
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => 'Consulta DIPROVE realizada.',
                    'data' => [
                        'placa' => '1443IZC',
                        'clase' => 'CAMION',
                        'anio' => 'POR DETERMINAR',
                        'marca' => 'VOLVO',
                        'chasis_vin' => 'YV2H5A8CXRA222230',
                        'motor' => 'S/N',
                        'datos_tecnicos' => ['tipo' => 'F12', 'color' => 'AZUL'],
                        'resultado_peritaje' => ['tipo_documento' => 'REVENIDO QUIMICO'],
                        'foto' => null,
                        'pestanas_inferiores' => ['AUTENTICIDAD' => null],
                        'raw_payload' => ['page_title' => 'DENUNCIAS-GRAL bolivia (N442)'],
                    ],
                ]);
        });

        $result = app(DiproveSyncService::class)->consultar(558, $this->userId, '1443IZC');

        $this->assertTrue($result['ok']);
        $this->assertDatabaseHas('diprove_lookups', [
            'user_id' => $this->userId,
            'telegram_user_id' => 558,
            'identificador' => '1443IZC',
            'status' => 'ok',
            'error_code' => null,
        ]);
        $this->assertDatabaseHas('diprove_records', [
            'placa' => '1443IZC',
            'clase' => 'CAMION',
            'marca' => 'VOLVO',
            'chasis_vin' => 'YV2H5A8CXRA222230',
            'motor' => 'S/N',
        ]);
    }

    public function test_diprove_lookup_marks_login_required_response_as_not_parsed(): void
    {
        $this->mock(DiproveClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->with('847EAY')
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => 'Consulta DIPROVE realizada.',
                    'data' => [
                        'placa' => '847EAY',
                        'clase' => null,
                        'marca' => null,
                        '_adapter_needs_login_flow' => true,
                        'raw_payload' => ['body_excerpt' => 'Iniciar sesión'],
                    ],
                ]);
        });

        $result = app(DiproveSyncService::class)->consultar(558, $this->userId, '847EAY');

        $this->assertFalse($result['ok']);
        $this->assertSame('diprove_not_parsed', $result['code']);
        $this->assertNull($result['record']);
        $this->assertDatabaseHas('diprove_lookups', [
            'identificador' => '847EAY',
            'status' => 'error',
            'error_code' => 'diprove_not_parsed',
        ]);
        $this->assertDatabaseCount('diprove_records', 0);
    }

    public function test_diprove_lookup_persists_failed_search_audit(): void
    {
        $this->mock(DiproveClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->with('847EAY')
                ->andReturn([
                    'ok' => false,
                    'code' => 'diprove_no_results',
                    'message' => 'No se encontraron registros DIPROVE para 847EAY.',
                    'data' => null,
                ]);
        });

        $result = app(DiproveSyncService::class)->consultar(558, $this->userId, '847EAY');

        $this->assertFalse($result['ok']);
        $this->assertSame('diprove_no_results', $result['code']);
        $this->assertDatabaseHas('diprove_lookups', [
            'identificador' => '847EAY',
            'status' => 'error',
            'error_code' => 'diprove_no_results',
        ]);
        $this->assertDatabaseCount('diprove_records', 0);
    }
}
