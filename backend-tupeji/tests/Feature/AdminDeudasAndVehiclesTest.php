<?php

namespace Tests\Feature;

use App\Models\BotSourceSnapshot;
use App\Models\ConsultationLog;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminDeudasAndVehiclesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_admin_deudas_index_shows_payload_details_and_filtered_total(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        BotSourceSnapshot::query()->create([
            'user_id' => $admin->id,
            'telegram_user_id' => 8597175112,
            'source' => 'deuda',
            'identificador' => '847EAY',
            'client_event_id' => 'evt-deuda-1',
            'result' => 'created',
            'payload' => [
                'criterio' => 'PTA',
                'identificador' => '847EAY',
                'vehiculo' => ['Placa PTA' => '847EAY', 'Póliza' => '18378095'],
                'deudas' => [],
                'total' => '1.234,50',
            ],
            'fetched_at' => now(),
        ]);

        BotSourceSnapshot::query()->create([
            'telegram_user_id' => 8597175113,
            'source' => 'deuda',
            'identificador' => 'POL 999999',
            'client_event_id' => 'evt-deuda-2',
            'result' => 'created',
            'payload' => [
                'criterio' => 'POLIZA',
                'vehiculo' => ['Placa PTA' => 'ABC123', 'Póliza' => '999999'],
                'total' => '0,00',
            ],
            'fetched_at' => now(),
        ]);

        BotSourceSnapshot::query()->create([
            'telegram_user_id' => 8597175113,
            'source' => 'bsisa',
            'identificador' => 'OTRO',
            'client_event_id' => 'evt-bsisa-1',
            'result' => 'created',
            'payload' => [],
            'fetched_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/deudas')
            ->assertOk()
            ->assertSee('847EAY')
            ->assertSee('PTA')
            ->assertSee('18378095')
            ->assertSee('Bs. 1.234,50')
            ->assertSee('amontoya')
            ->assertSee('público')
            ->assertSee('2'); // Solo snapshots source=deuda

        $this->actingAs($admin)
            ->get('/admin/deudas?q=847EAY')
            ->assertOk()
            ->assertSee('847EAY')
            ->assertDontSee('POL 999999');
    }

    public function test_admin_deudas_show_renders_payload_and_rejects_other_sources(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        $deuda = BotSourceSnapshot::query()->create([
            'telegram_user_id' => 8597175112,
            'source' => 'deuda',
            'identificador' => '847EAY',
            'client_event_id' => 'evt-show-1',
            'result' => 'created',
            'payload' => [
                'criterio' => 'PTA',
                'vehiculo' => ['Placa PTA' => '847EAY'],
                'deudas' => [['gestion' => '2025', 'monto' => '500,00']],
                'total' => '500,00',
                'notas' => 'Consulta en vivo',
            ],
            'fetched_at' => now(),
        ]);

        $otro = BotSourceSnapshot::query()->create([
            'telegram_user_id' => 8597175112,
            'source' => 'bsisa',
            'identificador' => 'XYZ',
            'client_event_id' => 'evt-show-2',
            'result' => 'created',
            'payload' => [],
            'fetched_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get('/admin/deudas/'.$deuda->id)
            ->assertOk()
            ->assertSee('847EAY')
            ->assertSee('500,00')
            ->assertSee('Consulta en vivo');

        $this->actingAs($admin)
            ->get('/admin/deudas/'.$otro->id)
            ->assertNotFound();
    }

    public function test_admin_vehicles_searches_normalized_blob_and_exact_plate(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        Vehicle::factory()->create([
            'placa' => 'ZZZ999',
            'nro_poliza' => 'POL-TEST-9999',
            'marca' => 'Toyota',
            'modelo' => 'Corolla',
        ]);

        $this->actingAs($admin)
            ->get('/admin/vehiculos')
            ->assertOk()
            ->assertSee('847EAY')
            ->assertSee('ZZZ999');

        $this->actingAs($admin)
            ->get('/admin/vehiculos?q=corolla')
            ->assertOk()
            ->assertSee('ZZZ999')
            ->assertDontSee('847EAY');

        $this->actingAs($admin)
            ->get('/admin/vehiculos?q=ZZZ999')
            ->assertOk()
            ->assertSee('ZZZ999')
            ->assertDontSee('847EAY');
    }

    public function test_admin_bitacora_shows_inactive_banner_when_bot_has_not_reported(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        ConsultationLog::query()->create([
            'user_id' => null,
            'telegram_user_id' => 8597175112,
            'username' => 'público',
            'aplicacion' => 'RUAT',
            'dato_consultado' => '847EAY',
            'comando' => '/deuda',
            'estatus' => 'ok',
        ]);

        $this->actingAs($admin)
            ->get('/admin/bitacora')
            ->assertOk()
            ->assertSee('847EAY')
            ->assertSee('Bitácora inactiva');
    }
}
