<?php

namespace Tests\Feature;

use App\BsisaClient;
use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class BotBsisaConsumptionFlowTest extends TestCase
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
            'telegram_user_id' => 557,
            'chat_id' => 557,
            'status' => 'active',
            'linked_at' => now(),
        ]);
    }

    public function test_historial_persists_audit_and_consumption_rows(): void
    {
        $this->mock(BsisaClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('searchConsumption')
                ->once()
                ->with('847EAY', 'placa', 'rango', '01/10/2013', '31/12/2013')
                ->andReturn($this->consumptionSuccess());
        });

        $this->postJson('/api/bot/bsisa/historial', [
            'telegram_user_id' => 557,
            'identificador' => '847EAY',
            'tipo_identificador' => 'placa',
            'modalidad' => 'rango',
            'fecha_desde' => '01/10/2013',
            'fecha_hasta' => '31/12/2013',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'bsisa_historial')
            ->assertJsonPath('total', 2)
            ->assertJsonPath('data.0.placa', '847EAY')
            ->assertJsonPath('data.0.fecha_venta', '24/12/2013 07:41');

        $this->assertDatabaseHas('bsisa_consumption_queries', [
            'telegram_user_id' => 557,
            'query' => '847EAY',
            'tipo_identificador' => 'placa',
            'modalidad' => 'rango',
            'total' => 2,
            'status' => 'ok',
        ]);
        $this->assertDatabaseCount('bsisa_consumptions', 2);
        $this->assertDatabaseHas('bsisa_consumptions', [
            'placa' => '847EAY',
            'eeess' => 'GENEX V',
            'factura' => '315758',
            'fecha_venta' => '2013-12-24 07:41:00',
        ]);
    }

    public function test_historial_requires_an_approved_telegram_link(): void
    {
        $this->postJson('/api/bot/bsisa/historial', [
            'telegram_user_id' => 999,
            'identificador' => '847EAY',
            'modalidad' => 'dia',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertForbidden()
            ->assertJsonPath('code', 'not_linked');

        $this->assertDatabaseCount('bsisa_consumption_queries', 0);
        $this->assertDatabaseCount('bsisa_consumptions', 0);
    }

    public function test_historial_requires_dates_for_a_date_range(): void
    {
        $this->postJson('/api/bot/bsisa/historial', [
            'telegram_user_id' => 557,
            'identificador' => '847EAY',
            'modalidad' => 'rango',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'invalid_range');

        $this->assertDatabaseCount('bsisa_consumption_queries', 0);
    }

    public function test_historial_stores_failed_queries_for_audit(): void
    {
        $this->mock(BsisaClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('searchConsumption')
                ->once()
                ->andReturn([
                    'ok' => false,
                    'code' => 'period_too_long',
                    'message' => 'El periodo de consulta no puede ser mayor a 3 meses.',
                    'data' => null,
                ]);
        });

        $this->postJson('/api/bot/bsisa/historial', [
            'telegram_user_id' => 557,
            'identificador' => '847EAY',
            'modalidad' => 'rango',
            'fecha_desde' => '01/01/2013',
            'fecha_hasta' => '31/12/2013',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'period_too_long');

        $this->assertDatabaseHas('bsisa_consumption_queries', [
            'telegram_user_id' => 557,
            'query' => '847EAY',
            'status' => 'error',
            'error_code' => 'period_too_long',
            'total' => 0,
        ]);
    }

    public function test_consumption_html_parser_reads_the_results_table(): void
    {
        $html = '<table class="dtg" id="ctl00_MainContent_dtgVentas">'
            .'<thead><tr><th>EESS</th><th>NIT ESTACION</th><th>DEPARTAMENTO</th><th>PRODUCTO</th>'
            .'<th>RAZON SOCIAL</th><th>NIT CONSUMIDOR</th><th>FACTURA</th><th>NRO AUTORIZACION</th>'
            .'<th>CODIGO CONTROL</th><th>CANTIDAD</th><th>MONTO BS.</th><th>FECHA VENTA</th><th>PLACA</th></tr></thead>'
            .'<tbody><tr><td>GENEX V</td><td>1028553010</td><td>SANTA CRUZ</td><td>GASOLINA ESPECIAL</td>'
            .'<td>MILTON MORENO</td><td>2803587</td><td>315758</td><td>790400819564</td>'
            .'<td>29-7B-AA-E3-91</td><td>13,37</td><td>50</td><td>2013/12/24 07:41</td><td>847EAY</td></tr></tbody>'
            .'</table>';

        $rows = app(BsisaClient::class)->parseConsumptionHtml($html);

        $this->assertCount(1, $rows);
        $this->assertSame('GENEX V', $rows[0]['eeess']);
        $this->assertSame('29-7B-AA-E3-91', $rows[0]['codigo_control']);
        $this->assertSame('2013/12/24 07:41', $rows[0]['fecha_venta']);
        $this->assertSame('847EAY', $rows[0]['placa']);
    }

    /** @return array<string, mixed> */
    private function consumptionSuccess(): array
    {
        return [
            'ok' => true,
            'code' => null,
            'message' => '2 consumo(s) encontrado(s)',
            'data' => [
                [
                    'eeess' => 'GENEX V',
                    'nit_estacion' => '1028553010',
                    'departamento' => 'SANTA CRUZ',
                    'producto' => 'GASOLINA ESPECIAL',
                    'razon_social' => 'MILTON MORENO',
                    'nit_consumidor' => '2803587',
                    'factura' => '315758',
                    'nro_autorizacion' => '790400819564',
                    'codigo_control' => '29-7B-AA-E3-91',
                    'cantidad' => '13,37',
                    'monto_bs' => '50',
                    'fecha_venta' => '2013/12/24 07:41',
                    'placa' => '847EAY',
                ],
                [
                    'eeess' => 'BIOPETROL PIRAI',
                    'nit_estacion' => '2970556016',
                    'departamento' => 'SANTA CRUZ',
                    'producto' => 'GASOLINA ESPECIAL',
                    'razon_social' => 'MIGUEL MORENO',
                    'nit_consumidor' => '6287638',
                    'factura' => '238330',
                    'nro_autorizacion' => '790400828603',
                    'codigo_control' => '7D-E9-EF-EA-DD',
                    'cantidad' => '5,35',
                    'monto_bs' => '20',
                    'fecha_venta' => '2013/12/23 11:30',
                    'placa' => '847EAY',
                ],
            ],
        ];
    }
}
