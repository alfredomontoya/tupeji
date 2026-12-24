<?php

declare(strict_types=1);

namespace App;

use App\Services\AppCredentialStore;
use Carbon\Exceptions\InvalidFormatException;
use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class BsisaClient
{
    public const SESSION_CACHE_KEY = 'bsisa.session_cookies';

    private const MENU_TARGET = 'ctl00$menu';

    private const MENU_ARGUMENT = 'CONSULTA\\CONSULTA MOTORIZADO POLICIA';

    private const HISTORY_MENU_ARGUMENT = 'CONSULTA\\HISTORIAL CONSUMO POLICIA';

    private const CONSUMPTION_IDENTIFIER_MAP = [
        'placa' => '1',
        'chasis' => '3',
        'nit' => '5',
        'nit/ci' => '5',
        'nit_ci' => '5',
        'ci' => '5',
    ];

    private const CONSUMPTION_MODE_MAP = [
        'dia' => '1',
        'consumo_dia' => '1',
        'ultimos_12' => '2',
        'ultimos_12_consumos' => '2',
        'mes' => '3',
        'consumos_mes' => '3',
        'mes_anterior' => '4',
        'consumos_mes_anterior' => '4',
        'rango' => '5',
        'rango_fechas' => '5',
    ];

    private const CATEGORY_MAP = [
        'todos' => '6',
        'vehiculo' => '1',
        'moto' => '2',
        'maquinaria' => '3',
        'aeronave' => '9',
    ];

    private const QUERY_TYPE_MAP = [
        'placa' => '2',
        'barcode' => '1',
        'chasis' => '3',
        'cedula' => '5',
        'cédula' => '5',
        'ci' => '5',
    ];

    /** @return array<string, mixed> */
    public function configSummary(): array
    {
        return [
            'base_url' => $this->baseUrl(),
            'login_url' => $this->loginUrl(),
            'search_url' => $this->searchUrl(),
            'consumption_url' => $this->consumptionUrl(),
            'image_url' => $this->imageUrl(),
            'timeout_seconds' => $this->timeout(),
            'username_configured' => $this->username() !== '',
            'password_configured' => $this->password() !== '',
            'departamento' => $this->departamento(),
            'session_ttl_minutes' => $this->sessionTtlMinutes(),
            'max_file_bytes' => $this->maxFileBytes(),
            'max_files_per_row' => $this->maxFilesPerRow(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function loginWithCredentials(): array
    {
        $started = microtime(true);
        $username = $this->username();
        $password = $this->password();

        if ($username === '' || $password === '') {
            return $this->failure('missing_credentials', 'Configurá las credenciales de BSISA en el panel admin (/admin/aplicaciones)', null, $started);
        }

        $cookies = [];

        try {
            $loginPage = $this->request(fn () => Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->withoutRedirecting()
                ->get($this->loginUrl()), $cookies);

            $fields = $this->parseHiddenFields($loginPage->body());

            $login = $this->request(fn () => Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders($this->headers($cookies, $this->loginUrl()))
                ->withoutRedirecting()
                ->post($this->loginUrl(), [
                    '__LASTFOCUS' => $fields['__LASTFOCUS'] ?? '',
                    '__EVENTTARGET' => $fields['__EVENTTARGET'] ?? '',
                    '__EVENTARGUMENT' => $fields['__EVENTARGUMENT'] ?? '',
                    '__VIEWSTATE' => $fields['__VIEWSTATE'] ?? '',
                    '__EVENTVALIDATION' => $fields['__EVENTVALIDATION'] ?? '',
                    'ctl00$MainContent$cmbDepartamento' => $this->departamento(),
                    'ctl00$MainContent$loginUsuario$UserName' => $username,
                    'ctl00$MainContent$loginUsuario$Password' => $password,
                    'ctl00$MainContent$loginUsuario$btnIngresar' => 'Ingresar',
                ]), $cookies);

            $principal = $this->request(fn () => Http::timeout($this->timeout())
                ->withHeaders($this->headers($cookies, $this->loginUrl()))
                ->get($this->baseUrl().(string) config('services.bsisa.principal_path', '/ConsultasInterinstitucionales/Sitio/wfPrincipal.aspx')), $cookies);
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        if (! $this->isAuthenticatedPage($principal->body())) {
            return $this->failure('login_failed', 'BSISA no aceptó las credenciales o la sesión no quedó autenticada', $principal->status(), $started);
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Sesión iniciada correctamente',
            'cookies' => $cookies,
            'upstream_status' => $principal->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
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
            $result['cookies'],
            now()->addMinutes($this->sessionTtlMinutes()),
        );

        unset($result['cookies']);

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function ping(): array
    {
        $started = microtime(true);

        try {
            $response = Http::timeout($this->timeout())
                ->withHeaders($this->headers())
                ->get($this->loginUrl());
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        return [
            'ok' => $response->successful(),
            'code' => $response->successful() ? null : 'http_error',
            'message' => $response->successful() ? 'Sitio BSISA alcanzable' : 'El sitio BSISA devolvió un estado HTTP inesperado',
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * Consulta BSISA y devuelve las filas estructuradas.
     *
     * @return array<string, mixed>
     */
    public function search(string $identificador, string $categoria = 'todos', string $tipoConsulta = 'Placa'): array
    {
        $started = microtime(true);
        $result = $this->performSearch($identificador, $categoria, $tipoConsulta);

        if (! $result['ok'] && ($result['code'] ?? null) === 'session_expired') {
            $renewal = $this->renewSession();

            if (! $renewal['ok']) {
                return $renewal;
            }

            $result = $this->performSearch($identificador, $categoria, $tipoConsulta);
        }

        $result['duration_ms'] = $this->elapsed($started);

        return $result;
    }

    /**
     * Consulta el historial de consumo motorizado de BSISA.
     *
     * @return array<string, mixed>
     */
    public function searchConsumption(
        string $identificador,
        string $tipoIdentificador = 'placa',
        string $modalidad = 'rango',
        ?string $fechaDesde = null,
        ?string $fechaHasta = null,
    ): array {
        $started = microtime(true);
        $tipo = mb_strtolower(trim($tipoIdentificador), 'UTF-8');
        $modo = mb_strtolower(trim($modalidad), 'UTF-8');
        $esRango = in_array($modo, ['rango', 'rango_fechas'], true);

        if (! array_key_exists($tipo, self::CONSUMPTION_IDENTIFIER_MAP)) {
            return $this->failure('invalid_identifier_type', 'Tipo de identificador no válido', null, $started);
        }

        if (! array_key_exists($modo, self::CONSUMPTION_MODE_MAP)) {
            return $this->failure('invalid_period', 'Modalidad de consumo no válida', null, $started);
        }

        if ($esRango) {
            $rangeError = $this->validateConsumptionRange($fechaDesde, $fechaHasta);

            if ($rangeError !== null) {
                return $this->failure('invalid_range', $rangeError, null, $started);
            }
        }

        $result = $this->performConsumptionSearch(
            strtoupper(trim($identificador)),
            $tipo,
            $modo,
            $esRango ? trim((string) $fechaDesde) : null,
            $esRango ? trim((string) $fechaHasta) : null,
        );

        if (! $result['ok'] && ($result['code'] ?? null) === 'session_expired') {
            $renewal = $this->renewSession();

            if (! $renewal['ok']) {
                return $renewal;
            }

            $result = $this->performConsumptionSearch(
                strtoupper(trim($identificador)),
                $tipo,
                $modo,
                $esRango ? trim((string) $fechaDesde) : null,
                $esRango ? trim((string) $fechaHasta) : null,
            );
        }

        $result['duration_ms'] = $this->elapsed($started);

        return $result;
    }

    /**
     * Parsea la tabla "HISTORIAL DE CONSUMO MOTORIZADO".
     *
     * @return list<array<string, mixed>>
     */
    public function parseConsumptionHtml(string $html): array
    {
        $document = $this->loadDocument($html);

        if ($document === null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $rows = [];

        foreach ($xpath->query('//table[contains(@id, "dtgVentas")]//tr') ?: [] as $row) {
            $cells = [];

            foreach ($xpath->query('./th|./td', $row) ?: [] as $cell) {
                $cells[] = $this->normalizeText($cell->textContent);
            }

            if (count($cells) < 13 || $cells[0] === 'EESS') {
                continue;
            }

            $rows[] = [
                'eeess' => $cells[0],
                'nit_estacion' => $cells[1],
                'departamento' => $cells[2],
                'producto' => $cells[3],
                'razon_social' => $cells[4],
                'nit_consumidor' => $cells[5],
                'factura' => $cells[6],
                'nro_autorizacion' => $cells[7],
                'codigo_control' => $cells[8],
                'cantidad' => $cells[9],
                'monto_bs' => $cells[10],
                'fecha_venta' => $cells[11],
                'placa' => $cells[12],
            ];
        }

        return $rows;
    }

    /**
     * Descarga las fotos asociadas a una fila BSISA.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function fetchImages(array $row): array
    {
        $started = microtime(true);
        $cookies = $this->sessionCookies();

        if ($cookies === []) {
            return $this->failure('session_expired', 'Renovar sesión BSISA', null, $started);
        }

        $barcode = (string) ($row['img_barcode'] ?? $row['barcode'] ?? '');
        $estado = (string) ($row['img_estado'] ?? '1');
        $numeracion = (string) ($row['img_numeracion'] ?? '');
        $placa = (string) ($row['placa'] ?? 'BSISA');

        if ($barcode === '' || $numeracion === '') {
            return $this->failure('parse_error', 'La fila BSISA no tiene referencia de imágenes', null, $started);
        }

        $files = [];

        for ($tipo = 1; $tipo <= $this->maxFilesPerRow(); $tipo++) {
            $url = $this->imageUrl().'?'.http_build_query([
                'barcode' => $barcode,
                'estado' => $estado,
                'numeracion' => $numeracion,
                'tipo_imagen' => $tipo,
            ]).'&.jpg';

            try {
                $response = $this->request(fn () => Http::timeout($this->timeout())
                    ->withHeaders($this->headers($cookies, $this->searchUrl()))
                    ->get($url), $cookies);
            } catch (ConnectionException $exception) {
                return $this->failure('connection_error', $exception->getMessage(), null, $started);
            }

            if (! $response->successful()) {
                continue;
            }

            $content = $response->body();

            if ($content === '' || ! str_contains(strtolower((string) $response->header('Content-Type')), 'image')) {
                continue;
            }

            if (strlen($content) > $this->maxFileBytes()) {
                continue;
            }

            $files[] = [
                'file_name' => $this->safeFileName($placa)."_foto_{$tipo}.jpg",
                'content_type' => (string) $response->header('Content-Type'),
                'content' => $content,
            ];
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => count($files).' imagen(es) descargadas',
            'data' => $files,
            'upstream_status' => 200,
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * Descarga el PDF "Kardex Motorizado" de una fila BSISA.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    public function fetchKardex(array $row): array
    {
        $started = microtime(true);
        $identificador = (string) ($row['search_query'] ?? $row['placa'] ?? '');
        $categoria = (string) ($row['search_categoria'] ?? 'todos');
        $tipoConsulta = (string) ($row['search_tipo_consulta'] ?? 'Placa');

        $search = $this->search($identificador, $categoria, $tipoConsulta);

        if (! $search['ok']) {
            return $search;
        }

        $target = (string) ($row['kardex_target'] ?? '');

        foreach ($search['data'] ?? [] as $candidate) {
            if (($candidate['placa'] ?? null) === ($row['placa'] ?? null)
                && ($candidate['barcode'] ?? null) === ($row['barcode'] ?? null)) {
                $target = (string) ($candidate['kardex_target'] ?? $target);

                break;
            }
        }

        if ($target === '') {
            return $this->failure('parse_error', 'La fila BSISA no tiene enlace al kardex', null, $started);
        }

        /** @var array<string, string> $hidden */
        $hidden = $search['hidden_fields'] ?? [];
        $cookies = $this->sessionCookies();

        try {
            $response = $this->request(fn () => Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders($this->headers($cookies, $this->searchUrl()))
                ->post($this->searchUrl(), [
                    '__LASTFOCUS' => $hidden['__LASTFOCUS'] ?? '',
                    '__EVENTTARGET' => $target,
                    '__EVENTARGUMENT' => '',
                    '__VIEWSTATE' => $hidden['__VIEWSTATE'] ?? '',
                    '__EVENTVALIDATION' => $hidden['__EVENTVALIDATION'] ?? '',
                    'ctl00$MainContent$cmbCategoria' => $this->categoryValue($categoria),
                    'ctl00$MainContent$cmbConsulta' => $this->queryTypeValue($tipoConsulta),
                    'ctl00$MainContent$txtIdentificador' => $identificador,
                ]), $cookies);
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        if (! $response->successful()) {
            return $this->failure('http_error', 'BSISA devolvió un estado HTTP inesperado al descargar el kardex', $response->status(), $started);
        }

        $base64 = $this->parseKardexHtml($response->body());

        if ($base64 === null) {
            return $this->failure('parse_error', 'No se encontró el PDF del kardex en la respuesta de BSISA', $response->status(), $started);
        }

        $content = base64_decode(preg_replace('/\s+/', '', $base64) ?? '', true);

        if ($content === false || ! str_starts_with($content, '%PDF')) {
            return $this->failure('parse_error', 'El kardex descargado no es un PDF válido', $response->status(), $started);
        }

        if (strlen($content) > $this->maxFileBytes()) {
            return $this->failure('file_too_large', 'El kardex supera el tamaño máximo permitido', $response->status(), $started);
        }

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Kardex descargado',
            'data' => [
                'file_name' => $this->safeFileName((string) ($row['placa'] ?? 'BSISA')).'_kardex.pdf',
                'content_type' => 'application/pdf',
                'content' => $content,
            ],
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * Extrae los campos ocultos de un formulario ASP.NET WebForms.
     *
     * @return array<string, string>
     */
    public function parseHiddenFields(string $html): array
    {
        $document = $this->loadDocument($html);

        if ($document === null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $fields = [];

        foreach ($xpath->query('//input[@type="hidden"]') ?: [] as $input) {
            $name = (string) $input->getAttribute('name');

            if ($name !== '') {
                $fields[$name] = (string) $input->getAttribute('value');
            }
        }

        return $fields;
    }

    /**
     * Parsea la tabla de resultados de "CONSULTA MOTORIZADO POLICIA".
     *
     * @return list<array<string, mixed>>
     */
    public function parseSearchHtml(string $html): array
    {
        $document = $this->loadDocument($html);

        if ($document === null) {
            return [];
        }

        $xpath = new DOMXPath($document);
        $rows = [];

        foreach ($xpath->query('//table[contains(@id, "dtgConsultaMotorizado")]//tr') ?: [] as $row) {
            $cells = [];

            foreach ($xpath->query('./th|./td', $row) ?: [] as $cell) {
                $cells[] = $this->normalizeText($cell->textContent);
            }

            if (count($cells) < 8 || str_contains($cells[0], 'Barcode')) {
                continue;
            }

            $imageLink = null;

            foreach ($xpath->query('.//a[contains(@class, "verImagenes")]', $row) ?: [] as $link) {
                $imageLink = $link;

                break;
            }

            $postbackTarget = null;

            foreach ($xpath->query('.//a[contains(@href, "__doPostBack")]', $row) ?: [] as $link) {
                if (preg_match("/__doPostBack\\('([^']+)'/", (string) $link->getAttribute('href'), $matches) === 1) {
                    $postbackTarget = $matches[1];
                }
            }

            $placa = $cells[1] ?? '';

            if ($placa === '') {
                continue;
            }

            $rows[] = [
                'barcode' => $cells[0] ?? '',
                'placa' => $placa,
                'copia_placa' => $cells[2] ?? '',
                'lugar_registro' => $cells[3] ?? '',
                'fecha_registro' => $cells[4] ?? '',
                'mensaje' => $cells[5] ?? '',
                'img_barcode' => $imageLink?->getAttribute('title') ?? $cells[0] ?? '',
                'img_estado' => $imageLink?->getAttribute('type') ?? '1',
                'img_numeracion' => $imageLink?->getAttribute('id') ?? '',
                'kardex_target' => $postbackTarget,
            ];
        }

        return $rows;
    }

    public function parseKardexHtml(string $html): ?string
    {
        if (preg_match('/data:application\/pdf;base64,([A-Za-z0-9+\/=\s]+)/i', $html, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Extrae la marca del kardex PDF generado por BSISA.
     */
    public function parseKardexMarca(string $pdf): ?string
    {
        /** @var list<string> $tokens */
        $tokens = [];

        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $streams) === 0) {
            return null;
        }

        /** @var list<string> $rawStreams */
        $rawStreams = $streams[1] ?? [];

        foreach ($rawStreams as $stream) {
            $decoded = @gzuncompress($stream);

            if ($decoded === false) {
                $decoded = @gzinflate(substr($stream, 2));
            }

            if ($decoded === false) {
                continue;
            }

            preg_match_all('/\(((?:\\\\.|[^\\\\()])*)\)\s*Tj/s', $decoded, $matches);
            /** @var list<string> $streamTokens */
            $streamTokens = $matches[1] ?? [];
            $tokens = array_merge($tokens, $streamTokens);
        }

        foreach ($tokens as $index => $token) {
            if (preg_match('/Marca:\s*(\S.*)$/i', $token, $matches) === 1) {
                return $this->decodePdfText(trim($matches[1]));
            }

            if (preg_match('/Marca:\s*$/i', $token) === 1 && isset($tokens[$index + 1])) {
                return $this->decodePdfText(trim($tokens[$index + 1]));
            }
        }

        return null;
    }

    private function decodePdfText(string $value): ?string
    {
        $value = preg_replace_callback('/\\\\([0-7]{1,3})/', fn (array $m): string => chr(octdec($m[1])), $value) ?? $value;
        $value = str_replace(['\\(', '\\)', '\\\\'], ['(', ')', '\\'], $value);
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    private function parsePageMessage(string $html): string
    {
        $document = $this->loadDocument($html);

        if ($document === null) {
            return '';
        }

        $xpath = new DOMXPath($document);
        $nodes = $xpath->query('//*[@id="ctl00_MainContent_mensaje"]') ?: [];
        $node = $nodes->item(0);

        if ($node === null) {
            return '';
        }

        $style = strtolower((string) $node->getAttribute('style'));

        if (str_contains($style, 'display:none')) {
            return '';
        }

        return $this->normalizeText($node->textContent);
    }

    private function validateConsumptionRange(?string $fechaDesde, ?string $fechaHasta): ?string
    {
        if ($fechaDesde === null || trim($fechaDesde) === '' || $fechaHasta === null || trim($fechaHasta) === '') {
            return 'Debe enviar las fechas desde y hasta en formato dd/mm/aaaa.';
        }

        try {
            $desde = Carbon::createFromFormat('!d/m/Y', trim($fechaDesde));
            $hasta = Carbon::createFromFormat('!d/m/Y', trim($fechaHasta));
        } catch (InvalidFormatException) {
            return 'Las fechas deben tener el formato dd/mm/aaaa.';
        }

        if ($desde === false || $hasta === false) {
            return 'Las fechas no son válidas.';
        }

        if ($hasta->lt($desde)) {
            return 'La fecha hasta debe ser mayor o igual a la fecha desde.';
        }

        if ($hasta->gt($desde->copy()->addMonths(3))) {
            return 'El periodo de consulta no puede ser mayor a 3 meses.';
        }

        return null;
    }

    private function consumptionIdentifierValue(string $tipo): string
    {
        return self::CONSUMPTION_IDENTIFIER_MAP[$tipo] ?? '1';
    }

    private function consumptionModeValue(string $modo): string
    {
        return self::CONSUMPTION_MODE_MAP[$modo] ?? '5';
    }

    /**
     * @return array<string, mixed>
     */
    private function performSearch(string $identificador, string $categoria, string $tipoConsulta): array
    {
        $started = microtime(true);
        $cookies = $this->sessionCookies();

        if ($cookies === []) {
            $renewal = $this->renewSession();

            if (! $renewal['ok']) {
                return $renewal;
            }

            $cookies = $this->sessionCookies();
        }

        try {
            $searchPage = $this->openSearchPage($cookies);
            $hidden = $this->parseHiddenFields($searchPage->body());

            $response = $this->request(fn () => Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders($this->headers($cookies, $this->searchUrl(), $this->searchUrl()))
                ->post($this->searchUrl(), [
                    '__LASTFOCUS' => $hidden['__LASTFOCUS'] ?? '',
                    '__EVENTTARGET' => $hidden['__EVENTTARGET'] ?? '',
                    '__EVENTARGUMENT' => $hidden['__EVENTARGUMENT'] ?? '',
                    '__VIEWSTATE' => $hidden['__VIEWSTATE'] ?? '',
                    '__EVENTVALIDATION' => $hidden['__EVENTVALIDATION'] ?? '',
                    'ctl00$MainContent$cmbCategoria' => $this->categoryValue($categoria),
                    'ctl00$MainContent$cmbConsulta' => $this->queryTypeValue($tipoConsulta),
                    'ctl00$MainContent$txtIdentificador' => $identificador,
                    'ctl00$MainContent$btnBuscar' => 'BUSCAR',
                ]), $cookies);
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        $html = $response->body();

        if ($this->isLoginPage($html)) {
            return $this->failure('session_expired', 'Renovar sesión BSISA', $response->status(), $started, $html);
        }

        if (! $response->successful()) {
            return $this->failure('http_error', 'BSISA devolvió un estado HTTP inesperado', $response->status(), $started, $html);
        }

        $rows = $this->parseSearchHtml($html);

        foreach ($rows as &$row) {
            $row['search_query'] = $identificador;
            $row['search_categoria'] = $categoria;
            $row['search_tipo_consulta'] = $tipoConsulta;
        }

        unset($row);

        return [
            'ok' => true,
            'code' => null,
            'message' => 'Búsqueda realizada',
            'data' => $rows,
            'hidden_fields' => $this->parseHiddenFields($html),
            'html' => $html,
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * @param  array<string, string>  $cookies
     */
    private function openSearchPage(array &$cookies): Response
    {
        return $this->openMenuPage($cookies, self::MENU_ARGUMENT);
    }

    /**
     * @param  array<string, string>  $cookies
     */
    private function openHistoryPage(array &$cookies): Response
    {
        return $this->openMenuPage($cookies, self::HISTORY_MENU_ARGUMENT);
    }

    /**
     * @param  array<string, string>  $cookies
     */
    private function openMenuPage(array &$cookies, string $menuArgument): Response
    {
        $principalUrl = $this->baseUrl().(string) config('services.bsisa.principal_path', '/ConsultasInterinstitucionales/Sitio/wfPrincipal.aspx');
        $principal = $this->request(fn () => Http::timeout($this->timeout())
            ->withHeaders($this->headers($cookies, $this->loginUrl()))
            ->get($principalUrl), $cookies);

        $hidden = $this->parseHiddenFields($principal->body());

        return $this->request(fn () => Http::asForm()
            ->timeout($this->timeout())
            ->withHeaders($this->headers($cookies, $principalUrl, $principalUrl))
            ->post($principalUrl, [
                '__LASTFOCUS' => $hidden['__LASTFOCUS'] ?? '',
                '__EVENTTARGET' => self::MENU_TARGET,
                '__EVENTARGUMENT' => $menuArgument,
                '__VIEWSTATE' => $hidden['__VIEWSTATE'] ?? '',
                '__EVENTVALIDATION' => $hidden['__EVENTVALIDATION'] ?? '',
            ]), $cookies);
    }

    /**
     * @param  array<string, string>  $cookies
     * @return array<string, mixed>
     */
    private function performConsumptionSearch(
        string $identificador,
        string $tipo,
        string $modo,
        ?string $fechaDesde,
        ?string $fechaHasta,
    ): array {
        $started = microtime(true);
        $cookies = $this->sessionCookies();

        if ($cookies === []) {
            $renewal = $this->renewSession();

            if (! $renewal['ok']) {
                return $renewal;
            }

            $cookies = $this->sessionCookies();
        }

        try {
            $historyPage = $this->openHistoryPage($cookies);
            $hidden = $this->parseHiddenFields($historyPage->body());
            $payload = $hidden;
            $payload['__LASTFOCUS'] = '';
            $payload['__EVENTTARGET'] = '';
            $payload['__EVENTARGUMENT'] = '';
            $payload['ctl00$MainContent$cmdOpcionBusqueda'] = $this->consumptionIdentifierValue($tipo);
            $payload['ctl00$MainContent$txtDato'] = $identificador;
            $payload['ctl00$MainContent$rbListaModaliddades'] = $this->consumptionModeValue($modo);
            $payload['ctl00$MainContent$txtFechaDesde'] = $fechaDesde ?? now()->format('d/m/Y');
            $payload['ctl00$MainContent$txtFechaHasta'] = $fechaHasta ?? now()->format('d/m/Y');
            $payload['ctl00$MainContent$btnBuscar'] = 'Ver Consulta';

            $response = $this->request(fn () => Http::asForm()
                ->timeout($this->timeout())
                ->withHeaders($this->headers($cookies, $this->consumptionUrl(), $this->consumptionUrl()))
                ->post($this->consumptionUrl(), $payload), $cookies);
        } catch (ConnectionException $exception) {
            return $this->failure('connection_error', $exception->getMessage(), null, $started);
        }

        $html = $response->body();

        if ($this->isLoginPage($html)) {
            return $this->failure('session_expired', 'Renovar sesión BSISA', $response->status(), $started, $html);
        }

        if (! $response->successful()) {
            return $this->failure('http_error', 'BSISA devolvió un estado HTTP inesperado', $response->status(), $started, $html);
        }

        $message = $this->parsePageMessage($html);

        if ($message !== '') {
            $code = str_contains(mb_strtolower($message, 'UTF-8'), '3 meses')
                ? 'period_too_long'
                : 'upstream_validation';

            return $this->failure($code, $message, $response->status(), $started, $html);
        }

        $rows = $this->parseConsumptionHtml($html);

        foreach ($rows as &$row) {
            $row['search_query'] = $identificador;
            $row['search_tipo_identificador'] = $tipo;
            $row['search_modalidad'] = $modo;
            $row['search_fecha_desde'] = $fechaDesde;
            $row['search_fecha_hasta'] = $fechaHasta;
        }

        unset($row);

        return [
            'ok' => true,
            'code' => null,
            'message' => count($rows).' consumo(s) encontrado(s)',
            'data' => $rows,
            'hidden_fields' => $this->parseHiddenFields($html),
            'html' => $html,
            'upstream_status' => $response->status(),
            'duration_ms' => $this->elapsed($started),
        ];
    }

    /**
     * @param  array<string, string>  $cookies
     */
    private function request(callable $callback, array &$cookies): Response
    {
        /** @var Response $response */
        $response = $callback();
        $this->mergeCookies($cookies, $response);

        return $response;
    }

    /**
     * @param  array<string, string>  $cookies
     */
    private function mergeCookies(array &$cookies, Response $response): void
    {
        $headers = $response->header('Set-Cookie');
        $values = is_array($headers) ? $headers : ($headers === null ? [] : [$headers]);

        foreach ($values as $header) {
            foreach (explode(',', (string) $header) as $cookie) {
                $pair = explode(';', trim($cookie), 2)[0];
                $pieces = explode('=', $pair, 2);

                if (count($pieces) !== 2) {
                    continue;
                }

                $name = trim($pieces[0]);

                if ($name !== '') {
                    $cookies[$name] = trim($pieces[1]);
                }
            }
        }
    }

    /**
     * @return array<string, string>
     */
    private function sessionCookies(): array
    {
        /** @var mixed $cached */
        $cached = Cache::get(self::SESSION_CACHE_KEY);

        return is_array($cached) ? $cached : [];
    }

    /**
     * @param  array<string, string>  $cookies
     * @return array<string, string>
     */
    private function headers(array $cookies = [], ?string $referer = null, ?string $origin = null): array
    {
        $headers = [
            'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
        ];

        if ($cookies !== []) {
            $parts = [];

            foreach ($cookies as $name => $value) {
                $parts[] = $name.'='.$value;
            }

            $headers['Cookie'] = implode('; ', $parts);
        }

        if ($referer !== null) {
            $headers['Referer'] = $referer;
        }

        if ($origin !== null) {
            $headers['Origin'] = $origin;
        }

        return $headers;
    }

    private function isLoginPage(string $html): bool
    {
        return str_contains($html, 'wfAutenticacion.aspx') || str_contains($html, 'ANH\\usuario');
    }

    private function isAuthenticatedPage(string $html): bool
    {
        return str_contains($html, 'wfPrincipal.aspx') && str_contains($html, 'CONSULTA MOTORIZADO POLICIA');
    }

    private function loadDocument(string $html): ?DOMDocument
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $encoding = mb_check_encoding($html, 'UTF-8') ? 'UTF-8' : 'ISO-8859-1';
        $utf8 = mb_convert_encoding($html, 'UTF-8', $encoding);
        $entities = mb_encode_numericentity($utf8, [0x80, 0x10FFFF, 0, 0], 'UTF-8');
        $loaded = $document->loadHTML('<?xml encoding="UTF-8"?>'.$entities);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $document : null;
    }

    private function normalizeText(string $text): string
    {
        $decoded = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = str_replace("\u{00A0}", ' ', $decoded);
        $collapsed = preg_replace('/\s+/u', ' ', $decoded) ?? $decoded;

        return trim($collapsed);
    }

    private function safeFileName(string $value): string
    {
        $clean = preg_replace('/[^A-Za-z0-9_-]+/', '_', $value) ?? 'BSISA';

        return $clean === '' ? 'BSISA' : $clean;
    }

    private function categoryValue(string $categoria): string
    {
        return self::CATEGORY_MAP[mb_strtolower(trim($categoria), 'UTF-8')] ?? '6';
    }

    private function queryTypeValue(string $tipoConsulta): string
    {
        return self::QUERY_TYPE_MAP[mb_strtolower(trim($tipoConsulta), 'UTF-8')] ?? '2';
    }

    private function username(): string
    {
        return AppCredentialStore::forApp('BSISA')['username'];
    }

    private function password(): string
    {
        return AppCredentialStore::forApp('BSISA')['password'];
    }

    private function departamento(): string
    {
        return trim((string) config('services.bsisa.departamento', 'LA PAZ'));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('services.bsisa.base_url', 'https://hydro.anh.gob.bo'), '/');
    }

    private function loginUrl(): string
    {
        return $this->baseUrl().(string) config('services.bsisa.login_path', '/ConsultasInterinstitucionales/Sitio/Persona/wfAutenticacion.aspx');
    }

    private function searchUrl(): string
    {
        return $this->baseUrl().(string) config('services.bsisa.search_path', '/ConsultasInterinstitucionales/Sitio/Listados/wfConsultaMotorizados.aspx');
    }

    private function consumptionUrl(): string
    {
        return $this->baseUrl().(string) config('services.bsisa.consumption_path', '/ConsultasInterinstitucionales/Sitio/Listados/wfHistorialConsumoMotorizados.aspx');
    }

    private function imageUrl(): string
    {
        return $this->baseUrl().(string) config('services.bsisa.image_path', '/ConsultasInterinstitucionales/Sitio/Listados/wfVerImagen.aspx');
    }

    private function timeout(): int
    {
        return max(1, (int) config('services.bsisa.timeout', 25));
    }

    private function sessionTtlMinutes(): int
    {
        return max(1, (int) config('services.bsisa.session_ttl_minutes', 30));
    }

    private function maxFileBytes(): int
    {
        return max(1, (int) config('services.bsisa.max_file_bytes', 20971520));
    }

    private function maxFilesPerRow(): int
    {
        return max(1, (int) config('services.bsisa.max_files_per_row', 10));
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
            'data' => null,
            'html' => $html,
            'upstream_status' => $status,
            'duration_ms' => $this->elapsed($started),
        ];
    }
}
