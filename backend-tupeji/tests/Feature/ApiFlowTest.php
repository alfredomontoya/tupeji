<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_seeded_data_is_available(): void
    {
        $this->assertGreaterThanOrEqual(27, User::query()->count());
        $this->assertSame(10, Vehicle::query()->count());
    }

    public function test_health_endpoint_is_available(): void
    {
        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_health_reports_degraded_when_database_is_unavailable(): void
    {
        config()->set('database.connections.sqlite_broken', [
            'driver' => 'sqlite',
            'database' => 'C:\\no-existe\\tupeji-health-test.sqlite',
            'prefix' => '',
        ]);
        DB::setDefaultConnection('sqlite_broken');

        try {
            $this->getJson('/api/health')
                ->assertStatus(503)
                ->assertJsonPath('status', 'degraded')
                ->assertJsonPath('database', 'down');
        } finally {
            DB::setDefaultConnection('sqlite');
        }
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->postJson('/api/auth/login', [
            'username' => 'jperez',
            'password' => 'incorrecta',
            'device_id' => 'device-test',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_credentials');
    }

    public function test_login_rejects_pending_and_rejected_users(): void
    {
        $this->postJson('/api/auth/login', [
            'username' => 'mlopez',
            'password' => 'Policia123',
            'device_id' => 'device-test',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'pending_approval')
            ->assertJsonPath('message', 'Tu solicitud está pendiente de aprobación');

        $this->postJson('/api/auth/login', [
            'username' => 'cramirez',
            'password' => 'Policia123',
            'device_id' => 'device-test',
        ])
            ->assertForbidden()
            ->assertJsonPath('code', 'rejected')
            ->assertJsonPath('message', 'Tu solicitud fue rechazada');
    }

    public function test_login_binds_device_and_search_is_accent_insensitive(): void
    {
        $token = $this->loginApproved('device-search');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'PEREZ'],
            $this->authHeaders($token, 'device-search'),
        )
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', '1234-ABC')
            ->assertJsonPath('data.0.propietario_nombre', 'José Pérez');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'maria'],
            $this->authHeaders($token, 'device-search'),
        )
            ->assertOk()
            ->assertJsonPath('total', 4);

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'honda civic'],
            $this->authHeaders($token, 'device-search'),
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', '5678-XYZ');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'color rojo'],
            $this->authHeaders($token, 'device-search'),
        )
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonCount(2, 'data');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'honda civic, color rojo'],
            $this->authHeaders($token, 'device-search'),
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', '5678-XYZ');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'perez'],
            $this->authHeaders($token, 'otro-device'),
        )
            ->assertForbidden()
            ->assertJsonPath('code', 'device_mismatch');
    }

    public function test_diprove_vehicle_fields_are_returned_and_searchable(): void
    {
        $token = $this->loginApproved('device-diprove');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => '847EAY'],
            $this->authHeaders($token, 'device-diprove'),
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', '847EAY')
            ->assertJsonPath('data.0.nro_poliza', '18378095')
            ->assertJsonPath('data.0.clase', 'VAGONETA')
            ->assertJsonPath('data.0.marca', 'SUZUKI')
            ->assertJsonPath('data.0.tipo', 'SIDEKICK')
            ->assertJsonPath('data.0.anio', 1994)
            ->assertJsonPath('data.0.modelo', '1994')
            ->assertJsonPath('data.0.numero_motor', 'G16R167772')
            ->assertJsonPath('data.0.numero_chasis', '2S3TE02V2R6411297')
            ->assertJsonPath('data.0.cilindrada', '1600')
            ->assertJsonPath('data.0.traccion', '(SIMPLE)')
            ->assertJsonPath('data.0.numero_puertas', 5)
            ->assertJsonPath('data.0.color', 'GUINDO')
            ->assertJsonPath('data.0.combustible', 'GASOLINA')
            ->assertJsonPath('data.0.procedencia', 'ESTADOS UNIDOS')
            ->assertJsonPath('data.0.pais', 'ESTADOS UNIDOS')
            ->assertJsonPath('data.0.radicatoria', 'SANTA CRUZ DE LA SIERRA')
            ->assertJsonPath('data.0.servicio', 'PARTICULAR')
            ->assertJsonPath('data.0.propietario_ci', 'CI 3268561 SC')
            ->assertJsonPath('data.0.propietario_nombre', 'HENRRIED ALVINA MORO ARTEAGA')
            ->assertJsonPath('data.0.observaciones', 'No existen observaciones para el vehículo al 19/11/2026 10:06:30');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'numero motor G16R167772'],
            $this->authHeaders($token, 'device-diprove'),
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', '847EAY');

        $this->postJson(
            '/api/vehiculos/buscar',
            ['query' => 'chasis 2S3TE02V2R6411297'],
            $this->authHeaders($token, 'device-diprove'),
        )
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.0.placa', '847EAY');
    }

    public function test_register_creates_pending_request_and_rejects_duplicates(): void
    {
        $payload = [
            'nombres' => 'Ana Prueba Test',
            'ci' => '9999999-LP',
            'fecha_nacimiento' => '1993-03-03',
            'direccion' => 'Calle Uno 123',
            'telefono' => '71111111',
            'device_id' => 'device-registro',
        ];

        $this->postJson('/api/auth/register', $payload)
            ->assertCreated()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('data.estado', 'pendiente')
            ->assertJsonPath('data.has_credentials', false);

        $this->postJson('/api/auth/register', $payload)
            ->assertStatus(409)
            ->assertJsonPath('code', 'duplicate_ci');
    }

    public function test_authenticated_user_can_change_password(): void
    {
        $token = $this->loginApproved('device-password');
        $headers = $this->authHeaders($token, 'device-password');

        $this->postJson('/api/auth/change-password', [
            'current_password' => 'incorrecta',
            'password' => 'NuevaClave123',
            'password_confirmation' => 'NuevaClave123',
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'invalid_current_password');

        $this->postJson('/api/auth/change-password', [
            'current_password' => 'Policia123',
            'password' => 'NuevaClave123',
            'password_confirmation' => 'NuevaClave123',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->getJson('/api/auth/me', $headers)->assertOk();

        $this->postJson('/api/auth/login', [
            'username' => 'jperez',
            'password' => 'Policia123',
            'device_id' => 'device-password',
        ])
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_credentials');

        $this->postJson('/api/auth/login', [
            'username' => 'jperez',
            'password' => 'NuevaClave123',
            'device_id' => 'device-password',
        ])->assertOk();
    }

    public function test_admin_can_approve_registration_and_new_user_can_login(): void
    {
        $this->postJson('/api/auth/register', [
            'nombres' => 'Nuevo Usuario',
            'ci' => '2233445-LP',
            'fecha_nacimiento' => '1993-03-03',
            'direccion' => 'Calle Dos 456',
            'telefono' => '72222222',
            'device_id' => 'reg-device',
        ])->assertCreated();

        $pendingUser = User::query()->where('ci', '2233445-LP')->firstOrFail();

        $this->withHeader('X-Admin-Token', 'tupeji-admin-token')
            ->postJson("/api/admin/solicitudes/{$pendingUser->id}/aprobar")
            ->assertOk()
            ->assertJsonPath('message', 'Solicitud aprobada correctamente')
            ->assertJsonPath('credentials.username', 'usuario2233445')
            ->assertJsonPath('credentials.password', 'Policia123');

        $this->postJson('/api/auth/login', [
            'username' => 'usuario2233445',
            'password' => 'Policia123',
            'device_id' => 'reg-device',
        ])->assertOk()->assertJsonPath('status', 'ok');
    }

    public function test_admin_endpoints_require_the_admin_token(): void
    {
        $this->postJson('/api/admin/solicitudes/2/aprobar')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_admin_token');
    }

    public function test_authenticated_user_can_read_profile_and_logout(): void
    {
        $token = $this->loginApproved('device-profile');

        $this->getJson('/api/auth/me', $this->authHeaders($token, 'device-profile'))
            ->assertOk()
            ->assertJsonPath('user.username', 'jperez');

        $this->postJson('/api/auth/logout', [], $this->authHeaders($token, 'device-profile'))
            ->assertOk()
            ->assertJsonPath('status', 'ok');

        $this->getJson('/api/auth/me', $this->authHeaders($token, 'device-profile'))
            ->assertUnauthorized()
            ->assertJsonPath('code', 'invalid_token');
    }

    /** @return array<string, string> */
    private function authHeaders(string $token, string $deviceId): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'X-Device-ID' => $deviceId,
        ];
    }

    private function loginApproved(string $deviceId): string
    {
        $response = $this->postJson('/api/auth/login', [
            'username' => 'jperez',
            'password' => 'Policia123',
            'device_id' => $deviceId,
        ])->assertOk();

        return (string) $response->json('token');
    }
}
