<?php

namespace Tests\Feature;

use App\Models\AppCredential;
use App\Models\ConsultationLog;
use App\Models\Role;
use App\Models\TelegramLink;
use App\Models\User;
use App\Services\ConsultationLogQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config(['tupeji.bot_api_secret' => 'bot-secret-test']);
    }

    public function test_web_panel_allows_only_approved_admin_users(): void
    {
        $this->post('/login', ['username' => 'policia1', 'password' => 'Policia123'])
            ->assertSessionHasErrors('acceso');
        $this->get('/admin/usuarios')->assertRedirect('/login');

        $this->post('/login', ['username' => 'amontoya', 'password' => '123456789'])
            ->assertRedirect('/admin/usuarios');
        $this->get('/admin/usuarios')->assertOk()->assertSee('policia2');

        $this->post('/logout')->assertRedirect('/login');
        $this->get('/admin/usuarios')->assertRedirect('/login');

        $pendingAdmin = User::query()->where('username', 'guarachi')->firstOrFail();
        $pendingAdmin->update(['estado' => 'pendiente']);
        $this->post('/login', ['username' => 'guarachi', 'password' => '123456789'])
            ->assertSessionHasErrors('acceso');
    }

    public function test_bot_status_exposes_multiple_roles_and_admin_flag(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];

        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 9001,
            'username' => 'policia2',
            'password' => 'Policia123',
        ], $headers)->assertOk()->assertJsonPath('user.roles', ['bsisa', 'ruat']);

        $this->getJson('/api/bot/auth/status?telegram_user_id=9001', $headers)
            ->assertOk()
            ->assertJsonPath('linked', true)
            ->assertJsonPath('is_admin', false)
            ->assertJsonPath('roles', ['bsisa', 'ruat']);

        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 9002,
            'username' => 'amontoya',
            'password' => '123456789',
        ], $headers)->assertOk();

        $this->getJson('/api/bot/auth/status?telegram_user_id=9002', $headers)
            ->assertOk()
            ->assertJsonPath('is_admin', true)
            ->assertJsonPath('roles', ['admin']);
    }

    public function test_admin_can_create_edit_and_deactivate_users_with_multiple_roles(): void
    {
        $this->actingAs(User::query()->where('username', 'amontoya')->firstOrFail());

        $this->post('/admin/usuarios', [
            'nombres' => 'Sargento Test',
            'grado' => 'Sgto',
            'ci' => '9999001-LP',
            'fecha_nacimiento' => '1992-05-10',
            'telefono' => '71234567',
            'direccion' => 'Av. Central',
            'username' => 'nuevoagente',
            'password' => 'ClaveSegura123',
            'estado' => 'aprobado',
            'roles' => ['bsisa', 'ruat'],
        ])->assertRedirect('/admin/usuarios');

        $user = User::query()->where('username', 'nuevoagente')->firstOrFail();
        $this->assertSame('Sgto', $user->grado);
        $this->assertSame('71234567', $user->telefono);
        $this->assertSame('Av. Central', $user->direccion);
        $this->assertSame('9999001-LP', $user->ci);
        $this->assertSame(['bsisa', 'ruat'], $user->roleSlugs());

        TelegramLink::query()->create([
            'user_id' => $user->id,
            'telegram_user_id' => 9101,
            'status' => 'active',
            'linked_at' => now(),
        ]);

        $this->put('/admin/usuarios/'.$user->id, [
            'nombres' => 'Sargento Test',
            'grado' => 'Subteniente',
            'ci' => '9999001-LP',
            'fecha_nacimiento' => '1992-05-10',
            'telefono' => '71234568',
            'direccion' => 'Av. Central 2',
            'username' => 'nuevoagente',
            'estado' => 'aprobado',
            'roles' => ['admin', 'diprove'],
        ])->assertRedirect('/admin/usuarios');

        $user->refresh();
        $this->assertSame('Subteniente', $user->grado);
        $this->assertSame(['admin', 'diprove'], $user->roleSlugs());
        $this->assertTrue($user->isAdmin());

        $this->delete('/admin/usuarios/'.$user->id)->assertRedirect('/admin/usuarios');
        $user->refresh();
        $this->assertSame('rechazado', $user->estado);
        $this->assertSame('revoked', TelegramLink::query()->where('telegram_user_id', 9101)->value('status'));
    }

    public function test_app_credentials_are_encrypted_and_served_only_to_authorized_bot(): void
    {
        $this->actingAs(User::query()->where('username', 'amontoya')->firstOrFail());

        $this->post('/admin/aplicaciones/RUAT', [
            'username' => 'ruat_user',
            'password' => 'super-secreto-ruat',
        ])->assertRedirect('/admin/aplicaciones');

        $raw = DB::table('app_credentials')->where('app', 'RUAT')->first();
        $this->assertNotNull($raw);
        $this->assertNotSame('super-secreto-ruat', $raw->password);

        $credential = AppCredential::query()->where('app', 'RUAT')->firstOrFail();
        $this->assertSame('super-secreto-ruat', $credential->password);

        $headers = ['X-Bot-Secret' => 'bot-secret-test'];
        $this->getJson('/api/bot/config/credentials?app=RUAT', $headers)
            ->assertOk()
            ->assertJsonPath('configured', true)
            ->assertJsonPath('username', 'ruat_user')
            ->assertJsonPath('password', 'super-secreto-ruat');

        $this->getJson('/api/bot/config/credentials?app=RUAT')
            ->assertUnauthorized();

        $this->post('/admin/aplicaciones/RUAT', [
            'username' => 'ruat_user',
            'password' => '',
        ])->assertRedirect('/admin/aplicaciones');
        $this->assertSame('super-secreto-ruat', AppCredential::query()->where('app', 'RUAT')->firstOrFail()->password);

        $this->delete('/admin/aplicaciones/RUAT')->assertRedirect('/admin/aplicaciones');
        $this->getJson('/api/bot/config/credentials?app=RUAT', $headers)
            ->assertOk()
            ->assertJsonPath('configured', false);
    }

    public function test_consultation_logs_record_each_app_and_date_filters_are_inclusive(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];
        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 9201,
            'username' => 'policia2',
            'password' => 'Policia123',
        ], $headers)->assertOk();

        $base = [
            'telegram_user_id' => 9201,
            'identificador' => '847EAY',
            'tipo' => 'PTA',
            'eventos' => [
                ['aplicacion' => 'RUAT', 'dato_consultado' => '847EAY', 'comando' => '/ruat', 'estatus' => 'ok'],
                ['aplicacion' => 'BSISA', 'dato_consultado' => '847EAY', 'comando' => '/bsisa', 'estatus' => 'empty'],
            ],
        ];

        $this->postJson('/api/bot/consultas/registrar', $base, $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok');
        $this->assertSame(2, ConsultationLog::query()->count());
        $this->assertDatabaseHas('consultation_logs', [
            'username' => 'policia2',
            'aplicacion' => 'RUAT',
            'dato_consultado' => '847EAY',
            'comando' => '/ruat',
            'estatus' => 'ok',
        ]);
        $this->assertDatabaseHas('consultation_logs', [
            'username' => 'policia2',
            'aplicacion' => 'BSISA',
            'comando' => '/bsisa',
            'estatus' => 'empty',
        ]);

        $hoy = ConsultationLogQuery::run('policia2', 'hoy');
        $this->assertCount(2, $hoy['logs']);

        $mes = ConsultationLogQuery::run('policia2', 'mes');
        $this->assertCount(2, $mes['logs']);

        $fecha = ConsultationLogQuery::run('policia2', 'fecha', now()->format('d/m/y'));
        $this->assertCount(2, $fecha['logs']);
        $this->assertSame('00:00:00', $fecha['desde']->format('H:i:s'));
        $this->assertSame('23:59:59', $fecha['hasta']->format('H:i:s'));

        $rango = ConsultationLogQuery::run('policia2', 'rango', now()->subDays(1)->format('d/m/y'), now()->format('d/m/y'));
        $this->assertCount(2, $rango['logs']);

        $sinRegistros = ConsultationLogQuery::run('policia2', 'fecha', now()->subDays(2)->format('d/m/y'));
        $this->assertCount(0, $sinRegistros['logs']);
    }

    public function test_telegram_bitacora_api_requires_admin_and_respects_date_filter(): void
    {
        $headers = ['X-Bot-Secret' => 'bot-secret-test'];
        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 9301,
            'username' => 'policia2',
            'password' => 'Policia123',
        ], $headers)->assertOk();

        $this->postJson('/api/bot/auth/link', [
            'telegram_user_id' => 9302,
            'username' => 'amontoya',
            'password' => '123456789',
        ], $headers)->assertOk();

        $now = now();
        ConsultationLog::query()->create([
            'user_id' => User::query()->where('username', 'policia2')->value('id'),
            'telegram_user_id' => 9301,
            'username' => 'policia2',
            'aplicacion' => 'DIPROVE',
            'dato_consultado' => '1443IZC',
            'comando' => '/diprove',
            'estatus' => 'ok',
            'fecha_hora' => $now->copy()->startOfDay(),
        ]);
        ConsultationLog::query()->create([
            'user_id' => User::query()->where('username', 'policia2')->value('id'),
            'telegram_user_id' => 9301,
            'username' => 'policia2',
            'aplicacion' => 'RUAT',
            'dato_consultado' => '847EAY',
            'comando' => 'placa',
            'estatus' => 'ok',
            'fecha_hora' => $now->copy()->subDays(3),
        ]);

        $payload = [
            'telegram_user_id' => 9301,
            'usuario' => 'policia2',
            'filtro' => 'hoy',
        ];
        $this->postJson('/api/bot/bitacora/consultar', $payload, $headers)
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');

        $this->postJson('/api/bot/bitacora/consultar', [
            ...$payload,
            'telegram_user_id' => 9302,
        ], $headers)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.aplicacion', 'DIPROVE');

        $this->postJson('/api/bot/bitacora/consultar', [
            ...$payload,
            'telegram_user_id' => 9302,
            'filtro' => 'fecha',
            'fecha' => $now->subDays(3)->format('d/m/y'),
        ], $headers)
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.aplicacion', 'RUAT');

        $this->postJson('/api/bot/bitacora/consultar', [
            ...$payload,
            'telegram_user_id' => 9302,
            'filtro' => 'fecha',
            'fecha' => '31/99/26',
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_date');
    }

    public function test_seeders_assign_expected_roles(): void
    {
        $this->assertSame(['admin'], User::query()->where('username', 'amontoya')->firstOrFail()->roleSlugs());
        $this->assertSame(['admin'], User::query()->where('username', 'guarachi')->firstOrFail()->roleSlugs());
        $this->assertSame(['diprove'], User::query()->where('username', 'policia1')->firstOrFail()->roleSlugs());
        $this->assertSame(['bsisa', 'ruat'], User::query()->where('username', 'policia2')->firstOrFail()->roleSlugs());
        $this->assertCount(5, Role::query()->get());
        $this->assertDatabaseHas('roles', ['slug' => 'deuda']);
    }

    public function test_admin_can_assign_deuda_role(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/usuarios', [
                'nombres' => 'Usuario Deuda',
                'ci' => '999998877',
                'username' => 'deudero',
                'password' => 'Clave1234',
                'estado' => 'aprobado',
                'roles' => ['deuda'],
            ])
            ->assertRedirect();

        $user = User::query()->where('username', 'deudero')->firstOrFail();
        $this->assertSame(['deuda'], $user->roleSlugs());
        $this->assertFalse($user->hasRole('ruat'));
    }

    public function test_app_credentials_are_stored_encrypted_and_never_seeded_by_default(): void
    {
        $this->assertSame(0, DB::table('app_credentials')->count());

        foreach (['RUAT', 'BSISA', 'DIPROVE'] as $app) {
            AppCredential::query()->create([
                'app' => $app,
                'username' => 'usuario-'.strtolower($app),
                'password' => 'clave-prueba-'.$app,
            ]);

            $raw = DB::table('app_credentials')->where('app', $app)->first();
            $this->assertNotNull($raw);
            $this->assertNotSame('clave-prueba-'.$app, $raw->password);
            $this->assertSame('clave-prueba-'.$app, AppCredential::query()->where('app', $app)->firstOrFail()->password);
        }
    }

    public function test_web_bitacora_defaults_to_all_users_including_public_queries(): void
    {
        $admin = User::query()->where('username', 'amontoya')->firstOrFail();
        ConsultationLog::query()->create([
            'user_id' => $admin->id,
            'telegram_user_id' => 8597175112,
            'username' => $admin->username,
            'aplicacion' => 'BSISA',
            'dato_consultado' => '847EAY',
            'comando' => '/historial',
            'estatus' => 'ok',
        ]);
        ConsultationLog::query()->create([
            'user_id' => null,
            'telegram_user_id' => 8597175113,
            'username' => 'público',
            'aplicacion' => 'RUAT',
            'dato_consultado' => 'POL 18378095',
            'comando' => '/deuda',
            'estatus' => 'empty',
        ]);

        $this->actingAs($admin)
            ->get('/admin/bitacora')
            ->assertOk()
            ->assertSee('847EAY')
            ->assertSee('/historial')
            ->assertSee('POL 18378095')
            ->assertSee('/deuda');
    }
}
