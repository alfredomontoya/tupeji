<?php

namespace App\Http\Middleware;

use App\Models\AuthToken;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTokenIsValid
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $authorization = (string) $request->header('Authorization', '');
        $deviceId = $request->header('X-Device-ID');

        if (! str_starts_with($authorization, 'Bearer ')) {
            return response()->json([
                'status' => 'error',
                'message' => 'Se requiere un token de autenticación',
                'code' => 'missing_token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $plainToken = trim(substr($authorization, 7));
        $token = AuthToken::query()
            ->where('token', hash('sha256', $plainToken))
            ->with('user')
            ->first();

        if ($token === null || $token->expires_at->isPast()) {
            return response()->json([
                'status' => 'error',
                'message' => 'El token de autenticación es inválido o expiró',
                'code' => 'invalid_token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        $user = $token->user;

        if (! $user instanceof User) {
            return response()->json([
                'status' => 'error',
                'message' => 'El token de autenticación es inválido o expiró',
                'code' => 'invalid_token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        if ($deviceId === null || $deviceId === '' || $deviceId !== $token->device_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'El dispositivo no coincide con el dispositivo autorizado',
                'code' => 'device_mismatch',
            ], Response::HTTP_FORBIDDEN);
        }

        $request->attributes->set('api_user', $user);
        $request->attributes->set('api_token', $token);

        return $next($request);
    }
}
