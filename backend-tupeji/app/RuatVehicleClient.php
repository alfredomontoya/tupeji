<?php

declare(strict_types=1);

namespace App;

use App\Services\AppCredentialStore;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class RuatVehicleClient
{
    public const SESSION_CACHE_KEY = 'ruat.session_cookie';

    private const SEARCH_PATH = '/PoliciaWeb/Comun/BuscarVehiculo/buscar.do';

    /** El formulario de búsqueda inicializa el estado de la página antes del POST. */
    private const SEARCH_FORM_PATH = '/PoliciaWeb/Consultas/ConsultasVehiculos/nuevaBusqueda.do';

    private const BEGIN_PATH = '/PoliciaWeb/Administracion/Autentificacion/begin.do';

    private const LOGIN_PROBE_PATH = '/PoliciaWeb/Administracion/Autentificacion/obtenerAlcaldia.do';

    private const LOGIN_ACTION_PATH = '/PoliciaWeb/Administracion/Autentificacion/Logear.do';

    /** @var list<string> */
    private const UNAUTHENTICATED_MESSAGES = [
        'usuario no autentificado',
        'usuario no autenticado',
    ];

    /** @var array<string, string> */
    private const MALFORMED_ENTITIES = [
        '&ntildeo' => 'ño',
    ];

    /** @var array<string, string> */
    private const ACCENTS = [
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ñ' => 'N',
        'Ü' => 'U', 'Ç' => 'C', 'À' => 'A', 'È' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U',
    ];

    /** @var array<string, string> */
    private const FIELD_MAP = [
        'PLACA' => 'placa',
        'PTA' => 'placa',
        'NRO POLIZA' => 'nro_poliza',
        'NUMERO POLIZA' => 'nro_poliza',
        'POLIZA' => 'nro_poliza',
        'CLASE' => 'clase',
        'MARCA' => 'marca',
        'TIPO' => 'tipo',
        'ANIO' => 'anio',
        'ANO FABRICACION' => 'anio',
        'MODELO' => 'modelo',
        'NUMERO MOTOR' => 'numero_motor',
        'NRO MOTOR' => 'numero_motor',
        'CHASIS' => 'numero_chasis',
        'NUMERO CHASIS' => 'numero_chasis',
        'CILINDRADA' => 'cilindrada',
        'TRACCION' => 'traccion',
        'NUMERO PUERTAS' => 'numero_puertas',
        'PUERTAS' => 'numero_puertas',
        'COLOR' => 'color',
        'COMBUSTIBLE' => 'combustible',
        'POTENCIA' => 'potencia',
        'CAPACIDAD CARGA TN' => 'capacidad_carga_tn',
        'CAPACIDAD ARRASTRE TN' => 'capacidad_arrastre_tn',
        'PROCEDENCIA' => 'procedencia',
        'PAIS' => 'pais',
        'RADICATORIA' => 'radicatoria',
        'SERVICIO' => 'servicio',
        'DOCUMENTO IDENTIFICACION' => 'propietario_ci',
        'NOMBRE RAZON SOCIAL' => 'propietario_nombre',
        'OBSERVACIONES' => 'observaciones',
        'ASEGURADORA' => 'aseguradora',
        'VENCE' => 'fecha_vencimiento',
        'ESTADO POLIZA' => 'estado_poliza',
    ];

    /**
     * Configuración pública para depuración. Nunca devuelve el valor de la cookie.
     *
     * @return array<string, mixed>
     */
    public function configSummary(): array
    {
        return [
            'base_url' => $this->baseUrl(),
            'search_url' => $this->searchUrl(),
            'timeout_seconds' => $this->timeout(),
            'session_cookie_configured' => $this->sessionCookie() !== '',
            'extra_cookies_configured' => trim((string) config('services.ruat.extra_cookies', '')) !== '',
            'username_configured' => AppCredentialStore::forApp('RUAT')['username'] !== '',
            'password_configured' => AppCredentialStore::forApp('RUAT')['password'] !== '',
            'session_ttl_minutes' => $this->sessionTtlMinutes(),
        ];
    }

    /**
     * Inicia sesión con las credenciales configuradas. Devuelve la cookie para que
     * el controlador la guarde en caché; nunca debe viajar en una respuesta HTTP.
     *
     * @return array<string, mixed>
     */
    public function loginWithCredentials(): array
    {
        $started = microtime(true);
        $credentials = AppCredentialStore::forApp('RUAT');
        $username = $credentials['username'];
        $password = $credentials['password'];

        if ($username === '' || $password === '') {
            return [
                'ok' => false,
                'code' => 'missing_credentials',
                'message' => 'Configurá las credenciales de RUAT en el panel admin (/admin/aplicaciones)',
                'upstream_status' => null,
                'duration_ms' => $this->elapsed($started),
            ];
        }

        try {
            $begin = Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->get($this->baseUrl().self::BEGIN_PATH);

            $cookie = $this->extractSessionCookie($begin, $this->sessionCookie());

            $probe = Http::timeout($this->timeout())
                ->withHeaders($this->headers($cookie))
                ->get($this->baseUrl().self::LOGIN_PROBE_PATH, ['valor' => $username]);

            $decoded = json_decode($probe->body(), true);
            $captcha = is_array($decoded) && isset($decoded['captcha'])
                ? strtoupper(trim((string) $decoded['captcha']))
                : null;

            if ($captcha === 'SI') {
                return [
                    'ok' => false,
                    'code' => 'captcha_required',
                    'message' => 'Este usuario requiere CAPTCHA: iniciá sesión manualmente y cargá la cookie en RUAT_SESSION_COOKIE',
                    'upstream_status' => $probe->status(),
                    'duration_ms' => $this->elapsed($started),
                ];
            }

            $login = Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders($this->headers($cookie))
                ->post($this->baseUrl().self::LOGIN_ACTION_PATH, [
                    '{actionForm.login}' => $username,
                    '{actionForm.password}' => $password,
                ]);

            $cookie = $this->extractSessionCookie($login, $cookie);

            $verification = Http::timeout($this->timeout())
                ->withHeaders($this->headers($cookie))
                ->get($this->searchUrl());
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        if ($this->htmlIndicatesUnauthenticated($verification->body())) {
            return [
                'ok' => false,
                'code' => 'login_failed',
                'message' => 'RUAT no aceptó las credenciales o la sesión no quedó autenticada',
                'upstream_status' => $verification->status(),
                'duration_ms' => $this->elapsed($started),
            ];
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Sesión iniciada correctamente',
            'captcha' => $captcha,
            'session_cookie' => $cookie,
            'upstream_status' => $verification->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * Renueva la sesión y la deja lista en caché para las siguientes consultas.
     *
     * @return array<string, mixed>
     */
    public function renewSession(): array
    {
        $result = $this->loginWithCredentials();

        if (! $result['ok']) {
            return $result;
        }

        Cache::put(
            self::SESSION_CACHE_KEY,
            $result['session_cookie'],
            now()->addMinutes($this->sessionTtlMinutes()),
        );

        unset($result['session_cookie']);

        return $result;
    }

    /**
     * Comprueba que el host público responda, sin necesitar credenciales.
     *
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        $started = microtime(true);

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->get($this->searchUrl());
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        return [
            'ok' => $response->successful(),
            'code' => $response->successful() ? null : 'http_error',
            'message' => $response->successful()
                ? 'Sitio RUAT alcanzable'
                : 'El sitio RUAT devolvió un estado HTTP inesperado',
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
            'requires_session' => $this->htmlIndicatesUnauthenticated($response->body()),
        ];
    }

    /**
     * Valida si la cookie configurada sigue autenticada. No realiza búsquedas.
     *
     * @return array<string, mixed>
     */
    public function checkSession(): array
    {
        $started = microtime(true);

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->get($this->searchUrl());
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        if (! $response->successful()) {
            return $this->failure('http_error', 'El sitio RUAT devolvió un estado HTTP inesperado', $response->status(), $started);
        }

        $expired = $this->htmlIndicatesUnauthenticated($response->body());

        return [
            'ok' => ! $expired,
            'code' => $expired ? 'session_expired' : null,
            'message' => $expired
                ? 'Renovar cookie de sesión RUAT'
                : 'La sesión RUAT parece vigente',
            'valid' => ! $expired,
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * Consulta si el usuario requiere CAPTCHA, sin enviar contraseña.
     *
     * @return array<string, mixed>
     */
    public function loginProbe(string $username): array
    {
        $started = microtime(true);
        $url = rtrim($this->baseUrl(), '/').self::LOGIN_PROBE_PATH;

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->get($url, ['valor' => $username]);
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        if (! $response->successful()) {
            return $this->failure('http_error', 'No se pudo consultar el estado de captcha', $response->status(), $started);
        }

        $body = $response->body();
        $decoded = json_decode($body, true);
        $captcha = null;

        if (is_array($decoded) && isset($decoded['captcha'])) {
            $captcha = strtoupper(trim((string) $decoded['captcha']));
        } elseif (preg_match('/"captcha"\s*:\s*"?\b(SI|NO)\b/i', $body, $matches) === 1) {
            $captcha = strtoupper($matches[1]);
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => $captcha === 'SI'
                ? 'Este usuario requiere CAPTCHA: no se puede automatizar el login con usuario/contraseña'
                : 'Este usuario no requiere CAPTCHA según el sondeo',
            'captcha' => $captcha,
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * Ejecuta la búsqueda real y devuelve el HTML junto con los campos interpretados.
     *
     * @return array<string, mixed>
     */
    public function search(string $identificador, string $tipo): array
    {
        $started = microtime(true);

        try {
            // El portal consume el estado del formulario en cada búsqueda; sin
            // este GET previo responde un error interno en lugar de los datos.
            Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->get($this->baseUrl().self::SEARCH_FORM_PATH);

            $postHeaders = $this->headers();
            $postHeaders['Referer'] = $this->baseUrl().self::SEARCH_FORM_PATH;
            $postHeaders['Origin'] = $this->baseUrl();

            $response = Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders($postHeaders)
                ->post($this->searchUrl(), [
                    '{actionForm.identificador}' => $identificador,
                    '{actionForm.tipo}' => $tipo,
                    'btnBuscar' => 'Buscar',
                ]);
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        $html = $response->body();

        if ($this->htmlIndicatesUnauthenticated($html)) {
            return $this->failure('session_expired', 'Renovar cookie de sesión RUAT', $response->status(), $started, $html);
        }

        if (! $response->successful()) {
            return $this->failure('http_error', 'El sitio RUAT devolvió un estado HTTP inesperado', $response->status(), $started, $html);
        }

        $parsed = $this->parseVehicleHtml($html);

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Búsqueda realizada',
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
            'html' => $html,
            'data' => $parsed['data'],
            'campos' => $parsed['campos'],
        ];
    }

    /**
     * @return array{data: array<string, string>, campos: array<string, string>}
     */
    private function parseVehicleHtml(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $encoding = mb_check_encoding($html, 'UTF-8') ? 'UTF-8' : 'ISO-8859-1';
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"?>'.mb_convert_encoding($html, 'HTML-ENTITIES', $encoding)
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (! $loaded) {
            return ['data' => [], 'campos' => []];
        }

        $xpath = new DOMXPath($document);
        $campos = [];

        foreach ($xpath->query('//tr') as $row) {
            $cells = [];

            foreach ($xpath->query('./th|./td', $row) as $cell) {
                $cells[] = [
                    'tag' => strtolower($cell->tagName),
                    'text' => $this->normalizeText($cell->textContent),
                ];
            }

            $index = 0;
            $total = count($cells);

            while ($index + 1 < $total) {
                $label = $cells[$index];
                $value = $cells[$index + 1];

                if ($label['tag'] === 'th' && $value['tag'] === 'td') {
                    if ($label['text'] !== '' && $value['text'] !== '') {
                        $campos[$label['text']] = $value['text'];
                    }

                    $index += 2;

                    continue;
                }

                $index++;
            }
        }

        if (preg_match('/Observaciones<\/h3>\s*<span[^>]*>(.*?)<\/span>/is', $html, $matches) === 1) {
            $observaciones = $this->normalizeText($matches[1]);

            if ($observaciones !== '') {
                $campos['Observaciones'] = $observaciones;
            }
        }

        $data = [];

        foreach ($campos as $label => $value) {
            $key = self::FIELD_MAP[$this->normalizeLabel($label)] ?? null;

            if ($key !== null) {
                $data[$key] = $value;
            }
        }

        return ['data' => $data, 'campos' => $campos];
    }

    private function normalizeText(string $text): string
    {
        $decoded = str_ireplace(
            array_keys(self::MALFORMED_ENTITIES),
            array_values(self::MALFORMED_ENTITIES),
            $text,
        );
        $decoded = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace("\u{00A0}", ' ', $decoded);
        $collapsed = preg_replace('/\s+/u', ' ', $decoded) ?? $decoded;

        return trim($collapsed, " \t\n\r\0\x0B:*-");
    }

    private function normalizeLabel(string $label): string
    {
        $upper = mb_strtoupper($label, 'UTF-8');
        $withoutAccents = strtr($upper, self::ACCENTS);

        return preg_replace('/[^A-Z0-9]+/', ' ', $withoutAccents) ?? $upper;
    }

    private function htmlIndicatesUnauthenticated(string $html): bool
    {
        $plain = strtolower(strip_tags(html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        foreach (self::UNAUTHENTICATED_MESSAGES as $message) {
            if (str_contains($plain, $message)) {
                return true;
            }
        }

        return false;
    }

    private function extractSessionCookie(Response $response, string $fallback): string
    {
        $setCookie = $response->header('Set-Cookie');

        if (is_string($setCookie) && preg_match('/JSESSIONID=([^;\s,]+)/i', $setCookie, $matches) === 1) {
            return 'JSESSIONID='.$matches[1];
        }

        return $fallback;
    }

    /** @return array<string, string> */
    private function headers(?string $cookie = null): array
    {
        $headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:47.0) Gecko/20100101 Firefox/47.0',
            'Accept' => 'text/html,application/xhtml+xml',
        ];

        $cookie ??= $this->sessionCookie();
        $extraCookies = trim((string) config('services.ruat.extra_cookies', ''));
        $parts = array_values(array_filter(
            [$cookie, $extraCookies],
            static fn (string $value): bool => $value !== '',
        ));

        if ($parts !== []) {
            $headers['Cookie'] = implode('; ', $parts);
        }

        return $headers;
    }

    private function sessionCookie(): string
    {
        $cached = Cache::get(self::SESSION_CACHE_KEY);

        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        return $this->normalizeCookie((string) config('services.ruat.session_cookie', ''));
    }

    /** Acepta tanto el valor suelto como la cookie completa copiada del navegador. */
    private function normalizeCookie(string $cookie): string
    {
        $cookie = trim($cookie);

        if ($cookie === '' || str_contains($cookie, ';')) {
            return $cookie;
        }

        if (str_starts_with(strtoupper($cookie), 'JSESSIONID=')) {
            return $cookie;
        }

        return 'JSESSIONID='.$cookie;
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.ruat.base_url', 'https://policia.ruat.gob.bo'), '/');
    }

    private function searchUrl(): string
    {
        return $this->baseUrl().(string) config('services.ruat.search_path', self::SEARCH_PATH);
    }

    private function sessionTtlMinutes(): int
    {
        return max(1, (int) config('services.ruat.session_ttl_minutes', 50));
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.ruat.timeout', 15));
    }

    private function elapsed(float $started): int
    {
        return (int) ((microtime(true) - $started) * 1000);
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $code, string $message, ?int $status, float $started, ?string $html = null): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'upstream_status' => $status,
            'duration_ms' => $this->elapsed($started),
            'html' => $html,
            'data' => null,
            'campos' => [],
        ];
    }
}
