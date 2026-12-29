<?php

namespace Tests\Feature;

use App\Models\BotSourceSnapshot;
use App\Models\ConsultationLog;
use App\Models\TelegramLink;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminShowViewsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_user_index_is_summarized_and_show_displays_contact_and_telegram_details(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();
        $user = User::factory()->create([
            'nombres' => 'Agente Resumen',
            'username' => 'agenteresumen',
            'telefono' => '73219876',
            'direccion' => 'Calle Resumen 456',
            'estado' => 'aprobado',
        ]);
        TelegramLink::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 778899001,
            'status' => 'active',
            'linked_at' => now(),
        ]);

        $index = $this->actingAs($admin)->get('/admin/usuarios?q=agenteresumen');
        $index->assertOk()
            ->assertSee('agenteresumen')
            ->assertDontSee('73219876')
            ->assertDontSee('Calle Resumen 456')
            ->assertDontSee('778899001')
            ->assertDontSee('<th class="px-4 py-3">Teléfono</th>', false)
            ->assertDontSee('<th class="px-4 py-3">Dirección</th>', false)
            ->assertDontSee('<th class="px-4 py-3">Telegram</th>', false)
            ->assertSee('aria-label="Ver detalle de agenteresumen"', false)
            ->assertSee('aria-label="Editar a agenteresumen"', false)
            ->assertSee('aria-label="Dar de baja a agenteresumen"', false)
            ->assertSee('<svg', false);

        $this->actingAs($admin)->get(route('web.usuarios.show', $user))
            ->assertOk()
            ->assertSee('73219876')
            ->assertSee('Calle Resumen 456')
            ->assertSee('778899001')
            ->assertSee('Fecha de nacimiento')
            ->assertSee('Vínculos de Telegram');
    }

    public function test_vehicle_index_is_summarized_and_show_displays_full_details(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();
        $vehicle = Vehicle::factory()->create([
            'placa' => 'RES123',
            'propietario_nombre' => 'Propietario Resumen',
            'propietario_ci' => '1234567-LP',
            'numero_chasis' => 'CHASIS-RESUMEN-999',
            'numero_motor' => 'MOTOR-RESUMEN-888',
            'observaciones' => 'Observación completa de prueba',
        ]);

        $index = $this->actingAs($admin)->get('/admin/vehiculos');
        $index->assertOk()
            ->assertSee('RES123')
            ->assertDontSee('CHASIS-RESUMEN-999')
            ->assertDontSee('1234567-LP')
            ->assertDontSee('Actualizado')
            ->assertSee('aria-label="Ver detalle del vehículo RES123"', false);

        $this->actingAs($admin)->get(route('web.vehiculos.show', $vehicle))
            ->assertOk()
            ->assertSee('Propietario Resumen')
            ->assertSee('1234567-LP')
            ->assertSee('CHASIS-RESUMEN-999')
            ->assertSee('MOTOR-RESUMEN-888')
            ->assertSee('Observación completa de prueba');
    }

    public function test_bitacora_show_displays_full_log_details(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();
        $log = ConsultationLog::query()->create([
            'user_id' => $admin->id,
            'telegram_user_id' => 554433221,
            'username' => $admin->username,
            'aplicacion' => 'RUAT',
            'dato_consultado' => 'PLACA-DETALLE',
            'comando' => '/ruat',
            'estatus' => 'ok',
            'fecha_hora' => now(),
        ]);

        $this->actingAs($admin)->get('/admin/bitacora')
            ->assertOk()
            ->assertSee('aria-label="Ver detalle del registro #'.$log->id.'"', false);

        $this->actingAs($admin)->get(route('web.bitacora.show', $log))
            ->assertOk()
            ->assertSee('PLACA-DETALLE')
            ->assertSee('/ruat')
            ->assertSee('554433221')
            ->assertSee('Usuario y Telegram');
    }

    public function test_all_listings_render_icon_actions(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        BotSourceSnapshot::query()->create([
            'user_id' => $admin->id,
            'telegram_user_id' => 123456789,
            'source' => 'deuda',
            'identificador' => 'ICON123',
            'client_event_id' => 'evt-icon-1',
            'result' => 'created',
            'payload' => ['criterio' => 'PTA', 'identificador' => 'ICON123'],
        ]);

        ConsultationLog::query()->create([
            'user_id' => $admin->id,
            'telegram_user_id' => 123456789,
            'username' => $admin->username,
            'aplicacion' => 'RUAT',
            'dato_consultado' => 'ICON123',
            'comando' => '/ruat',
            'estatus' => 'ok',
            'fecha_hora' => now(),
        ]);

        foreach (['/admin/usuarios', '/admin/vehiculos', '/admin/deudas', '/admin/bitacora'] as $url) {
            $this->actingAs($admin)->get($url)
                ->assertOk()
                ->assertSee('class="icon-btn"', false)
                ->assertSee('<svg', false);
        }
    }

    public function test_role_badges_have_distinct_colors_for_each_role(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();
        $user = User::query()->where('username', 'policia2')->firstOrFail();

        $index = $this->actingAs($admin)->get('/admin/usuarios?q=policia2');
        $index->assertOk()
            ->assertSee('badge-role-bsisa', false)
            ->assertSee('badge-role-ruat', false)
            ->assertDontSee('badge badge-dark', false);

        $this->actingAs($admin)->get(route('web.usuarios.show', $user))
            ->assertOk()
            ->assertSee('badge-role-bsisa', false)
            ->assertSee('badge-role-ruat', false);

        $css = file_get_contents(public_path('css/admin.css'));
        foreach (['admin', 'bsisa', 'ruat', 'diprove', 'deuda'] as $slug) {
            $this->assertStringContainsString(".badge-role-{$slug}{", $css);
            $this->assertStringContainsString("html[data-theme=\"dark\"] .badge-role-{$slug}{", $css);
        }
    }
}
