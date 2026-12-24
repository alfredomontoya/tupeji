<?php

declare(strict_types=1);

namespace App;

use App\Services\AppCredentialStore;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;
use Throwable;

class DiproveClient
{
    /**
     * Consulta DIPROVE mediante un adaptador externo (Playwright/Node).
     *
     * @return array<string, mixed>
     */
    public function search(string $placa): array
    {
        $placa = strtoupper(trim($placa));

        if ($placa === '') {
            return $this->failure('missing_placa', 'Falta la placa para consultar DIPROVE.');
        }

        $adapterPath = (string) config('services.diprove.adapter_path', base_path('diprove-adapter/search.mjs'));
        $nodeBin = (string) config('services.diprove.node_bin', 'node');
        $timeout = max(30, (int) config('services.diprove.timeout', 120));

        if (! is_file($adapterPath)) {
            return $this->failure(
                'adapter_not_configured',
                'No se encontró el adaptador DIPROVE (diprove-adapter/search.mjs).',
            );
        }

        $credentials = AppCredentialStore::forApp('DIPROVE');
        if ($credentials['username'] === '' || $credentials['password'] === '') {
            return $this->failure('missing_credentials', 'Configurá las credenciales de DIPROVE en el panel admin (/admin/aplicaciones).');
        }

        $process = new Process(
            [$nodeBin, $adapterPath, '--placa='.$placa],
            dirname($adapterPath),
            [
                'DIPROVE_URL' => (string) config('services.diprove.url', ''),
                'DIPROVE_USER' => $credentials['username'],
                'DIPROVE_PASSWORD' => $credentials['password'],
                'PATH' => getenv('PATH') ?: '',
                'SystemRoot' => getenv('SystemRoot') ?: '',
                'TEMP' => getenv('TEMP') ?: '',
                'TMP' => getenv('TMP') ?: '',
                'HOME' => getenv('HOME') ?: '',
                'APPDATA' => getenv('APPDATA') ?: '',
                'LOCALAPPDATA' => getenv('LOCALAPPDATA') ?: '',
                'USERPROFILE' => getenv('USERPROFILE') ?: '',
            ],
        );
        $process->setTimeout($timeout);

        try {
            $process->run();
        } catch (Throwable $exception) {
            Log::warning('DIPROVE adapter process failed', ['error' => $exception->getMessage(), 'placa' => $placa]);

            return $this->failure('diprove_adapter_error', 'No se pudo ejecutar el adaptador DIPROVE: '.$exception->getMessage());
        }

        $stdout = trim($process->getOutput());
        $stderr = trim($process->getErrorOutput());

        if (! $process->isSuccessful()) {
            Log::warning('DIPROVE adapter exited with error', [
                'placa' => $placa,
                'exit_code' => $process->getExitCode(),
                'stderr' => $stderr,
                'stdout' => $stdout,
            ]);

            return $this->failure(
                'diprove_adapter_error',
                $stderr !== '' ? $stderr : 'El adaptador DIPROVE terminó con error.',
            );
        }

        if ($stdout === '') {
            return $this->failure('diprove_empty_response', 'El adaptador DIPROVE no devolvió datos.');
        }

        /** @var mixed $decoded */
        $decoded = json_decode($stdout, true);

        if (! is_array($decoded)) {
            Log::warning('DIPROVE adapter returned invalid JSON', ['placa' => $placa, 'stdout' => $stdout]);

            return $this->failure('diprove_invalid_response', 'El adaptador DIPROVE devolvió una respuesta inválida.');
        }

        $ok = (bool) ($decoded['ok'] ?? false);

        if (! $ok) {
            return [
                'ok' => false,
                'code' => (string) ($decoded['code'] ?? 'diprove_error'),
                'message' => (string) ($decoded['message'] ?? 'No se pudo consultar DIPROVE.'),
                'data' => is_array($decoded['data'] ?? null) ? $decoded['data'] : null,
            ];
        }

        /** @var array<string, mixed> $data */
        $data = is_array($decoded['data'] ?? null) ? $decoded['data'] : [];

        return [
            'ok' => true,
            'code' => null,
            'message' => (string) ($decoded['message'] ?? 'Consulta DIPROVE realizada.'),
            'data' => $this->normalizeData($placa, $data),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeData(string $placa, array $data): array
    {
        $normalized = [
            'placa' => strtoupper(trim((string) ($data['placa'] ?? $placa))),
            'clase' => $this->nullableString($data['clase'] ?? null),
            'anio' => $this->nullableString($data['anio'] ?? null),
            'marca' => $this->nullableString($data['marca'] ?? null),
            'chasis_vin' => $this->nullableString($data['chasis_vin'] ?? null),
            'motor' => $this->nullableString($data['motor'] ?? null),
            'datos_tecnicos' => is_array($data['datos_tecnicos'] ?? null) ? $data['datos_tecnicos'] : [],
            'resultado_peritaje' => is_array($data['resultado_peritaje'] ?? null) ? $data['resultado_peritaje'] : [],
            'foto' => is_array($data['foto'] ?? null) ? $data['foto'] : null,
            'pestanas_inferiores' => is_array($data['pestanas_inferiores'] ?? null) ? $data['pestanas_inferiores'] : [],
            'raw_payload' => is_array($data['raw_payload'] ?? null) ? $data['raw_payload'] : $data,
        ];

        $raw = $normalized['raw_payload'];
        if (is_array($raw)) {
            $excerpt = (string) ($raw['body_excerpt'] ?? '');
            if (str_contains(mb_strtolower($excerpt), 'iniciar sesión') || str_contains(mb_strtolower($excerpt), 'iniciar sesion')) {
                $normalized['_adapter_needs_login_flow'] = true;
            }
        }

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $code, string $message): array
    {
        return [
            'ok' => false,
            'code' => $code,
            'message' => $message,
            'data' => null,
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
