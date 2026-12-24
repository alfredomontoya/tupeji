<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\AuthToken;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as ResponseStatus;

class AuthController extends Controller
{
    public function register(RegisterRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (User::query()->where('ci', $validated['ci'])->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ya existe una solicitud con esa cédula de identidad',
                'code' => 'duplicate_ci',
            ], ResponseStatus::HTTP_CONFLICT);
        }

        $username = $validated['username'] ?? null;

        if ($username !== null && User::query()->where('username', $username)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Ese nombre de usuario ya está en uso',
                'code' => 'duplicate_username',
            ], ResponseStatus::HTTP_CONFLICT);
        }

        $user = User::query()->create([
            'nombres' => $validated['nombres'],
            'ci' => $validated['ci'],
            'fecha_nacimiento' => $validated['fecha_nacimiento'],
            'direccion' => $validated['direccion'],
            'telefono' => $validated['telefono'],
            'device_id' => $validated['device_id'],
            'username' => $username,
            'password' => $validated['password'] ?? null,
            'estado' => 'pendiente',
            'rol' => 'ciudadano',
        ]);

        return response()->json([
            'status' => 'ok',
            'message' => 'Solicitud registrada. Pendiente de aprobación por el administrador.',
            'data' => [
                'id' => $user->id,
                'nombres' => $user->nombres,
                'ci' => $user->ci,
                'username' => $user->username,
                'estado' => $user->estado,
                'device_id' => $user->device_id,
                'has_credentials' => $user->username !== null && $user->password !== null,
            ],
        ], ResponseStatus::HTTP_CREATED);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $user = User::query()->where('username', $validated['username'])->first();

        if ($user === null || ! Hash::check($validated['password'], (string) $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usuario o contraseña incorrectos',
                'code' => 'invalid_credentials',
            ], ResponseStatus::HTTP_UNAUTHORIZED);
        }

        if ($user->estado === 'pendiente') {
            return response()->json([
                'status' => 'error',
                'message' => 'Tu solicitud está pendiente de aprobación',
                'code' => 'pending_approval',
            ], ResponseStatus::HTTP_FORBIDDEN);
        }

        if ($user->estado === 'rechazado') {
            return response()->json([
                'status' => 'error',
                'message' => 'Tu solicitud fue rechazada',
                'code' => 'rejected',
                'motivo_rechazo' => $user->motivo_rechazo,
            ], ResponseStatus::HTTP_FORBIDDEN);
        }

        if ($user->device_id === null) {
            $user->device_id = $validated['device_id'];
            $user->save();
        } elseif ($user->device_id !== $validated['device_id']) {
            return response()->json([
                'status' => 'error',
                'message' => 'Este dispositivo no está autorizado para esta cuenta',
                'code' => 'device_mismatch',
            ], ResponseStatus::HTTP_FORBIDDEN);
        }

        $plainToken = Str::random(64);
        $expiresAt = now()->addMinutes((int) config('tupeji.token_ttl_minutes'));

        $user->tokens()->create([
            'token' => hash('sha256', $plainToken),
            'device_id' => $validated['device_id'],
            'expires_at' => $expiresAt,
        ]);

        return response()->json([
            'status' => 'ok',
            'token' => $plainToken,
            'token_type' => 'Bearer',
            'expires_at' => $expiresAt->toISOString(),
            'user' => new UserResource($user),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'user' => new UserResource($this->authenticatedUser($request)),
        ]);
    }

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $this->authenticatedUser($request);
        $validated = $request->validated();

        if (! Hash::check($validated['current_password'], (string) $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'La contraseña actual es incorrecta',
                'code' => 'invalid_current_password',
            ], ResponseStatus::HTTP_UNPROCESSABLE_ENTITY);
        }

        $user->password = $validated['password'];
        $user->save();

        $currentToken = $request->attributes->get('api_token');
        $tokens = $user->tokens();

        if ($currentToken instanceof AuthToken) {
            $tokens->whereKeyNot($currentToken->getKey());
        }

        $tokens->delete();

        return response()->json([
            'status' => 'ok',
            'message' => 'Contraseña actualizada correctamente',
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->attributes->get('api_token');

        if ($token instanceof AuthToken) {
            $token->delete();
        }

        return response()->json([
            'status' => 'ok',
            'message' => 'Sesión cerrada correctamente',
        ]);
    }

    private function authenticatedUser(Request $request): User
    {
        $user = $request->attributes->get('api_user');

        if (! $user instanceof User) {
            abort(ResponseStatus::HTTP_UNAUTHORIZED);
        }

        return $user;
    }
}
