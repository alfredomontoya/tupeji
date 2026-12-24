<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RuatSearchRequest;
use App\RuatVehicleClient;
use App\Services\AppCredentialStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RuatTestController extends Controller
{
    public function __construct(private readonly RuatVehicleClient $client) {}

    public function config(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'config' => $this->client->configSummary(),
        ]);
    }

    public function login(): JsonResponse
    {
        return $this->respond($this->client->renewSession());
    }

    public function ping(): JsonResponse
    {
        return $this->respond($this->client->ping());
    }

    public function session(): JsonResponse
    {
        return $this->respond($this->client->checkSession());
    }

    public function loginProbe(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'username' => ['nullable', 'string', 'max:30'],
        ]);

        $username = $validated['username'] ?? AppCredentialStore::forApp('RUAT')['username'];

        if (! is_string($username) || $username === '') {
            return response()->json([
                'status' => 'error',
                'code' => 'missing_username',
                'message' => 'Indicá un username o configurá las credenciales de RUAT en el panel admin',
            ], 422);
        }

        return $this->respond($this->client->loginProbe($username));
    }

    public function search(RuatSearchRequest $request): JsonResponse
    {
        $identificador = (string) $request->input('identificador');
        $tipo = (string) ($request->input('tipo') ?? 'PTA');
        $result = $this->client->search($identificador, $tipo);

        if (! $result['ok'] && $result['code'] === 'session_expired') {
            $renewal = $this->client->renewSession();

            if (! $renewal['ok']) {
                return $this->respond($renewal);
            }

            $result = $this->client->search($identificador, $tipo);
        }

        if (! $result['ok']) {
            return $this->respond($result);
        }

        $payload = [
            'status' => 'ok',
            'identificador' => $identificador,
            'tipo' => $tipo,
            'total' => $result['data'] === [] ? 0 : 1,
            'data' => $result['data'],
            'campos' => $result['campos'],
            'duration_ms' => $result['duration_ms'],
        ];

        if ($request->boolean('raw') && config('app.debug') === true) {
            $payload['html'] = $result['html'];
        }

        return response()->json($payload);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function respond(array $result): JsonResponse
    {
        if ($result['ok']) {
            return response()->json(array_merge(['status' => 'ok'], $result));
        }

        $statusCode = match ($result['code']) {
            'session_expired' => 503,
            'captcha_required', 'missing_credentials' => 422,
            'login_failed' => 401,
            default => 502,
        };

        return response()->json([
            'status' => 'error',
            'code' => $result['code'],
            'message' => $result['message'],
            'upstream_status' => $result['upstream_status'],
            'duration_ms' => $result['duration_ms'],
        ], $statusCode);
    }
}
