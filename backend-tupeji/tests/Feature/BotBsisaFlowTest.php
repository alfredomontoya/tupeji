<?php

namespace Tests\Feature;

use App\BsisaClient;
use App\Models\BsisaVehicle;
use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class BotBsisaFlowTest extends TestCase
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
            'telegram_user_id' => 556,
            'chat_id' => 556,
            'status' => 'active',
            'linked_at' => now(),
        ]);
    }

    public function test_bsisa_search_persists_audit_and_rows_without_touching_local_vehicles(): void
    {
        $this->mock(BsisaClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andReturn($this->searchSuccess());
        });

        $this->postJson('/api/bot/bsisa/buscar', [
            'telegram_user_id' => 556,
            'identificador' => 'BSI001',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('source', 'bsisa')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', 'BSI001')
            ->assertJsonPath('data.0.barcode', '06800309097 1');

        $this->assertDatabaseHas('bsisa_queries', [
            'telegram_user_id' => 556,
            'query' => 'BSI001',
            'total' => 1,
            'status' => 'ok',
        ]);
        $this->assertDatabaseHas('bsisa_vehicles', [
            'placa' => 'BSI001',
            'barcode' => '06800309097 1',
        ]);
        $this->assertSame(
            '18/06/2013',
            BsisaVehicle::query()->where('placa', 'BSI001')->firstOrFail()->fecha_registro?->format('d/m/Y'),
        );
        $this->assertDatabaseCount('bsisa_query_results', 1);
        $this->assertDatabaseMissing('vehicles', ['placa' => 'BSI001']);
    }

    public function test_marcas_endpoint_reads_marca_from_the_bsisa_kardex(): void
    {
        $this->mock(BsisaClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andReturn($this->searchSuccess());
            $mock->shouldReceive('parseKardexMarca')
                ->andReturnUsing(fn (string $pdf): ?string => (new BsisaClient)->parseKardexMarca($pdf));
            $mock->shouldReceive('fetchKardex')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => 'Kardex descargado',
                    'data' => [
                        'file_name' => 'BSI001_kardex.pdf',
                        'content_type' => 'application/pdf',
                        'content' => $this->pdfConMarca('SUZUKI'),
                    ],
                ]);
        });

        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $search = $this->postJson('/api/bot/bsisa/buscar', [
            'telegram_user_id' => 556,
            'identificador' => 'BSI001',
        ], $headers)->assertOk();

        $rowToken = (int) $search->json('data.0.row_token');

        $this->postJson('/api/bot/bsisa/marcas', [
            'telegram_user_id' => 556,
            'row_tokens' => [$rowToken],
        ], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('marcas.'.$rowToken, 'SUZUKI');

        $this->assertDatabaseHas('bsisa_vehicles', [
            'id' => $rowToken,
            'marca' => 'SUZUKI',
        ]);
    }

    public function test_opening_a_row_stores_files_in_database_and_serves_their_bytes(): void
    {
        $this->mock(BsisaClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('search')
                ->once()
                ->andReturn($this->searchSuccess());
            $mock->shouldReceive('fetchImages')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => '1 imagen descargada',
                    'data' => [[
                        'file_name' => 'BSI001_foto_1.jpg',
                        'content_type' => 'image/jpeg',
                        'content' => 'fake-jpeg-bytes',
                    ]],
                ]);
            $mock->shouldReceive('parseKardexMarca')
                ->once()
                ->andReturnNull();
            $mock->shouldReceive('fetchKardex')
                ->once()
                ->andReturn([
                    'ok' => true,
                    'code' => null,
                    'message' => 'Kardex descargado',
                    'data' => [
                        'file_name' => 'BSI001_kardex.pdf',
                        'content_type' => 'application/pdf',
                        'content' => '%PDF-1.4 fake kardex',
                    ],
                ]);
        });

        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $search = $this->postJson('/api/bot/bsisa/buscar', [
            'telegram_user_id' => 556,
            'identificador' => 'BSI001',
        ], $headers)->assertOk();

        $rowToken = (int) $search->json('data.0.row_token');

        $row = $this->postJson('/api/bot/bsisa/fila', [
            'telegram_user_id' => 556,
            'row_token' => $rowToken,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('row.placa', 'BSI001')
            ->assertJsonPath('files.imagenes.0.file_name', 'BSI001_foto_1.jpg')
            ->assertJsonPath('files.kardex.file_name', 'BSI001_kardex.pdf');

        $imageId = (int) $row->json('files.imagenes.0.file_id');
        $kardexId = (int) $row->json('files.kardex.file_id');

        $this->assertDatabaseCount('bsisa_file_blobs', 2);
        $this->assertDatabaseCount('bsisa_files', 2);

        $this->postJson('/api/bot/bsisa/imagenes', [
            'telegram_user_id' => 556,
            'file_ids' => [$imageId],
        ], $headers)
            ->assertOk()
            ->assertJsonPath('files.0.file_id', $imageId)
            ->assertJsonPath('files.0.content_base64', base64_encode('fake-jpeg-bytes'));

        $this->postJson('/api/bot/bsisa/kardex', [
            'telegram_user_id' => 556,
            'file_id' => $kardexId,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('file.file_id', $kardexId)
            ->assertJsonPath('file.content_base64', base64_encode('%PDF-1.4 fake kardex'));
    }

    public function test_bsisa_requires_an_approved_telegram_link(): void
    {
        $this->postJson('/api/bot/bsisa/buscar', [
            'telegram_user_id' => 999,
            'identificador' => 'BSI001',
        ], ['X-Bot-Secret' => 'bot-secret-test'])
            ->assertForbidden()
            ->assertJsonPath('code', 'not_linked');

        $this->assertDatabaseCount('bsisa_queries', 0);
    }

    private function pdfConMarca(string $marca): string
    {
        $text = "BT\n(Marca: )Tj\n({$marca})Tj\nET";

        return "%PDF-1.4\n1 0 obj\n<< /Length 4 >>\nstream\n".gzcompress($text)."\nendstream\nendobj\n";
    }

    /** @return array<string, mixed> */
    private function searchSuccess(): array
    {
        return [
            'ok' => true,
            'code' => null,
            'message' => 'Busqueda realizada',
            'data' => [[
                'barcode' => '06800309097 1',
                'placa' => 'BSI001',
                'copia_placa' => '0',
                'lugar_registro' => 'SANTA CRUZ',
                'fecha_registro' => '18/06/2013',
                'mensaje' => 'CUIDE SU ETIQUETA B-SISA, NO LA ARRANQUE, NO LA RASPE',
                'img_barcode' => '06800309097 1',
                'img_estado' => '1',
                'img_numeracion' => '107252',
                'kardex_target' => 'ctl00$MainContent$dtgConsultaMotorizado$ctl02$ctl00',
                'search_query' => 'BSI001',
                'search_categoria' => 'todos',
                'search_tipo_consulta' => 'Placa',
            ]],
        ];
    }
}
