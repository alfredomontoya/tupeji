<?php

namespace Tests\Feature;

use App\Models\AppCredential;
use App\RuatVehicleClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RuatIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
        config()->set('cache.default', 'array');
        config()->set('services.ruat.session_cookie', 'JSESSIONID=fixture-cookie');
        config()->set('services.ruat.extra_cookies', '');
        AppCredential::query()->updateOrCreate(
            ['app' => 'RUAT'],
            ['username' => 'jperez', 'password' => 'clave-de-prueba'],
        );
    }

    public function test_ruat_routes_require_authentication(): void
    {
        $this->getJson('/api/ruat/ping')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'missing_token');
    }

    public function test_config_never_exposes_the_session_cookie_value(): void
    {
        $deviceId = 'device-ruat-config';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $response = $this->getJson('/api/ruat/config', $headers)
            ->assertOk()
            ->assertJsonPath('config.session_cookie_configured', true)
            ->assertJsonPath('config.username_configured', true)
            ->assertJsonPath('config.extra_cookies_configured', false)
            ->assertJsonPath('config.session_ttl_minutes', 50);

        $this->assertStringNotContainsString('fixture-cookie', (string) $response->getContent());
    }

    public function test_login_with_credentials_caches_the_session_without_exposing_it(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response('<html>begin</html>', 200, ['Set-Cookie' => 'JSESSIONID=abc; path=/']))
            ->pushResponse(Http::response('{"captcha":"NO"}', 200))
            ->pushResponse(Http::response('<html>menu</html>', 200, ['Set-Cookie' => 'JSESSIONID=def; path=/']))
            ->pushResponse(Http::response('<html><body>CONSULTA VEHICULOS DIPROVE</body></html>', 200))
            ->pushResponse(Http::response('<html>nueva búsqueda</html>', 200))
            ->pushResponse(Http::response($this->vehicleHtml(), 200));

        $deviceId = 'device-ruat-login';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $response = $this->postJson('/api/ruat/login', [], $headers)->assertOk();

        $this->assertSame('Sesión iniciada correctamente', $response->json('message'));
        $this->assertStringNotContainsString('JSESSIONID=def', (string) $response->getContent());
        $this->assertSame('JSESSIONID=def', Cache::get(RuatVehicleClient::SESSION_CACHE_KEY));

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'Logear.do')
                && str_contains(urldecode($request->body()), '{actionForm.login}')
                && str_contains(urldecode($request->body()), 'jperez');
        });

        $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)->assertOk();

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'buscar.do')
                && $request->hasHeader('Cookie', 'JSESSIONID=def');
        });
    }

    public function test_login_is_refused_when_the_user_requires_captcha(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response('<html>begin</html>', 200, ['Set-Cookie' => 'JSESSIONID=abc; path=/']))
            ->pushResponse(Http::response('{"captcha":"SI"}', 200));

        $deviceId = 'device-ruat-captcha';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $response = $this->postJson('/api/ruat/login', [], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'captcha_required');

        $this->assertStringNotContainsString('JSESSIONID=abc', (string) $response->getContent());
        $this->assertFalse(Cache::has(RuatVehicleClient::SESSION_CACHE_KEY));

        Http::assertSent(function ($request): bool {
            return ! str_contains($request->url(), 'Logear.do');
        });
    }

    public function test_ping_reports_public_site_reachability(): void
    {
        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response('<html><body>POLICIA</body></html>', 200),
        ]);

        $deviceId = 'device-ruat-ping';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->getJson('/api/ruat/ping', $headers)
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('ok', true)
            ->assertJsonPath('upstream_status', 200)
            ->assertJsonPath('requires_session', false);
    }

    public function test_session_detects_an_expired_cookie(): void
    {
        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response(
                '<h2>NOTIFICACION</h2><span>Usuario no autentificado</span>',
                200,
            ),
        ]);

        $deviceId = 'device-ruat-session';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->getJson('/api/ruat/session', $headers)
            ->assertStatus(503)
            ->assertJsonPath('code', 'session_expired')
            ->assertJsonPath('message', 'Renovar cookie de sesión RUAT');
    }

    public function test_login_probe_reads_the_captcha_flag_without_a_password(): void
    {
        Http::fake([
            '*obtenerAlcaldia.do*' => Http::response('{"captcha":"SI"}', 200),
        ]);

        $deviceId = 'device-ruat-probe';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->getJson('/api/ruat/login-probe', $headers)
            ->assertOk()
            ->assertJsonPath('captcha', 'SI');

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'obtenerAlcaldia.do')
                && str_contains($request->url(), 'valor=jperez');
        });
    }

    public function test_search_posts_the_form_and_parses_the_vehicle_html(): void
    {
        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response($this->vehicleHtml(), 200),
        ]);

        $deviceId = 'device-ruat-search';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $response = $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
            'tipo' => 'PTA',
        ], $headers);

        $response
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('data.placa', '847EAY')
            ->assertJsonPath('data.nro_poliza', '18378095')
            ->assertJsonPath('data.anio', '1994')
            ->assertJsonPath('data.marca', 'SUZUKI')
            ->assertJsonPath('data.color', 'GUINDO')
            ->assertJsonPath('data.numero_motor', 'G16R167772')
            ->assertJsonPath('data.numero_chasis', '2S3TE02V2R6411297')
            ->assertJsonPath('data.propietario_ci', 'CI 0000000 LP')
            ->assertJsonPath('data.propietario_nombre', 'NOMBRE DE PRUEBA');

        $this->assertStringContainsString('No existen observaciones', $response->json('data.observaciones'));
        $this->assertSame('847EAY', $response->json('campos.PTA'));
        $this->assertSame('18378095', $response->json('campos.Póliza'));

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'buscar.do')
                && $request->method() === 'POST'
                && str_contains($request->body(), '847EAY')
                && str_contains($request->body(), 'btnBuscar')
                && $request->hasHeader('Cookie', 'JSESSIONID=fixture-cookie');
        });
    }

    public function test_search_opens_the_search_form_before_posting(): void
    {
        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response($this->vehicleHtml(), 200),
        ]);

        $deviceId = 'device-ruat-form';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)->assertOk();

        Http::assertSentInOrder([
            fn ($request): bool => $request->method() === 'GET'
                && str_contains($request->url(), 'ConsultasVehiculos/nuevaBusqueda.do'),
            fn ($request): bool => $request->method() === 'POST'
                && str_contains($request->url(), 'buscar.do'),
        ]);
    }

    public function test_search_accepts_a_raw_jsessionid_value_from_the_env(): void
    {
        config()->set('services.ruat.session_cookie', 'fixture-cookie');

        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response($this->vehicleHtml(), 200),
        ]);

        $deviceId = 'device-ruat-raw-cookie';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)->assertOk();

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'buscar.do')
                && $request->hasHeader('Cookie', 'JSESSIONID=fixture-cookie');
        });
    }

    public function test_search_sends_both_ruat_cookies(): void
    {
        config()->set('services.ruat.extra_cookies', 'sl_authcookie=cookie-de-prueba');

        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response($this->vehicleHtml(), 200),
        ]);

        $deviceId = 'device-ruat-two-cookies';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)->assertOk();

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'buscar.do')
                && $request->hasHeader(
                    'Cookie',
                    'JSESSIONID=fixture-cookie; sl_authcookie=cookie-de-prueba',
                );
        });
    }

    public function test_search_renews_the_session_automatically_when_it_expires(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response('<html>nueva búsqueda</html>', 200))
            ->pushResponse(Http::response(
                '<h2>NOTIFICACION</h2><span>Usuario no autentificado</span>',
                200,
            ))
            ->pushResponse(Http::response('<html>begin</html>', 200, ['Set-Cookie' => 'JSESSIONID=renewed; path=/']))
            ->pushResponse(Http::response('{"captcha":"NO"}', 200))
            ->pushResponse(Http::response('<html>menu</html>', 200))
            ->pushResponse(Http::response('<html><body>CONSULTA VEHICULOS DIPROVE</body></html>', 200))
            ->pushResponse(Http::response('<html>nueva búsqueda</html>', 200))
            ->pushResponse(Http::response($this->vehicleHtml(), 200));

        $deviceId = 'device-ruat-renewal';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $response = $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)
            ->assertOk()
            ->assertJsonPath('data.placa', '847EAY');

        $this->assertSame('JSESSIONID=renewed', Cache::get(RuatVehicleClient::SESSION_CACHE_KEY));
        $this->assertStringNotContainsString('JSESSIONID', (string) $response->getContent());

        Http::assertSent(function ($request): bool {
            return str_contains($request->url(), 'buscar.do')
                && $request->method() === 'POST'
                && str_contains($request->body(), '847EAY')
                && $request->hasHeader('Cookie', 'JSESSIONID=renewed');
        });
    }

    public function test_search_returns_captcha_required_when_renewal_is_blocked(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response('<html>nueva búsqueda</html>', 200))
            ->pushResponse(Http::response(
                '<h2>NOTIFICACION</h2><span>Usuario no autentificado</span>',
                200,
            ))
            ->pushResponse(Http::response('<html>begin</html>', 200, ['Set-Cookie' => 'JSESSIONID=abc; path=/']))
            ->pushResponse(Http::response('{"captcha":"SI"}', 200));

        $deviceId = 'device-ruat-renewal-captcha';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $response = $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)
            ->assertUnprocessable()
            ->assertJsonPath('code', 'captcha_required');

        $this->assertStringNotContainsString('JSESSIONID', (string) $response->getContent());
        $this->assertFalse(Cache::has(RuatVehicleClient::SESSION_CACHE_KEY));

        Http::assertSent(function ($request): bool {
            return ! str_contains($request->url(), 'Logear.do');
        });
    }

    public function test_search_reports_login_failure_when_renewal_fails(): void
    {
        Http::fakeSequence()
            ->pushResponse(Http::response('<html>nueva búsqueda</html>', 200))
            ->pushResponse(Http::response(
                '<h2>NOTIFICACION</h2><span>Usuario no autentificado</span>',
                200,
            ))
            ->pushResponse(Http::response('<html>begin</html>', 200, ['Set-Cookie' => 'JSESSIONID=abc; path=/']))
            ->pushResponse(Http::response('{"captcha":"NO"}', 200))
            ->pushResponse(Http::response('<html>menu</html>', 200))
            ->pushResponse(Http::response(
                '<h2>NOTIFICACION</h2><span>Usuario no autentificado</span>',
                200,
            ));

        $deviceId = 'device-ruat-renewal-failed';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)
            ->assertStatus(401)
            ->assertJsonPath('code', 'login_failed');
    }

    public function test_search_includes_raw_html_only_when_requested(): void
    {
        Http::fake([
            '*policia.ruat.gob.bo*' => Http::response($this->vehicleHtml(), 200),
        ]);

        $deviceId = 'device-ruat-raw';
        $headers = $this->authHeaders($this->loginApproved($deviceId), $deviceId);

        $plain = $this->postJson('/api/ruat/search', [
            'identificador' => '847EAY',
        ], $headers)->assertOk();

        $this->assertArrayNotHasKey('html', $plain->json());

        $raw = $this->postJson('/api/ruat/search?raw=1', [
            'identificador' => '847EAY',
        ], $headers)->assertOk();

        $this->assertArrayHasKey('html', $raw->json());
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

    private function vehicleHtml(): string
    {
        return <<<'HTML'
        <html><head>
        <meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
        </head><body>
        <div id="ventana"><form id="frmImpDoc" method="post" action="">
        <table border="0">
        <tr><td><h1>CONSULTA VEHICULOS DIPROVE</h1><h2>Datos Vehiculo</h2></td></tr>
        <tr><td>
        <h3> Identificaci&oacute;n</h3><table border="0"><tr><th>PTA </th> <td>847EAY</td><th>P&oacute;liza </th> <td>18378095</td> </tr></table>
        <h3>Datos Veh&iacute;culo</h3><table border="0"><tr><th>Clase</th><td>VAGONETA</td></tr><tr><th>Marca</th><td>SUZUKI</td></tr><tr><th>Tipo</th><td>SIDEKICK</td></tr><tr><th>A&ntildeo Fabricaci&oacute;n</th><td>1994</td></tr><tr><th>Modelo</th><td>1994</td></tr><tr><th>N&uacute;mero Motor</th><td>G16R167772</td></tr><tr><th>N&uacute;mero Chasis</th><td>2S3TE02V2R6411297</td></tr><tr><th>Cilindrada</th><td>1600</td></tr><tr><th>Tracci&oacute;n</th><td> (SIMPLE)</td></tr><tr><th>N&uacute;mero Puertas</th><td>5</td></tr><tr><th>Color</th><td>GUINDO</td></tr><tr><th>Combustible</th><td>GASOLINA</td></tr><tr><th>Potencia</th><td></td></tr><tr><th>Capacidad Carga(Tn.)</th><td> </td></tr><tr><th>Capacidad Arrastre(Tn.)</th><td> </td></tr><tr><th>Procedencia</th><td>ESTADOS UNIDOS</td></tr><tr><th>Pa&iacute;s</th><td>ESTADOS UNIDOS</td></tr><tr><th>Radicatoria</th><td>SANTA CRUZ DE LA SIERRA</td></tr><tr><th>Servicio</th><td>PARTICULAR</td></tr></table>
        <h3>Propietario</h3><table><tr><th>Documento Identificaci&oacute;n</th><td>CI 0000000 LP</td></tr><tr><th>Nombre/Raz&oacute;n Social</th><td>NOMBRE DE PRUEBA</td></tr></table>
        </td></tr>
        <tr><td><h3>Observaciones</h3><span class="etiqueta">No existen observaciones para el veh&iacute;culo al 20/11/2026 12:37:49</span></td></tr>
        </table></form></div></body></html>
        HTML;
    }
}
