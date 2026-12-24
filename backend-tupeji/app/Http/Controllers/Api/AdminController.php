<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class AdminController extends Controller
{
    public function index(): JsonResponse
    {
        $solicitudes = User::query()
            ->where('estado', 'pendiente')
            ->latest()
            ->get();

        return response()->json([
            'status' => 'ok',
            'total' => $solicitudes->count(),
            'data' => UserResource::collection($solicitudes),
        ]);
    }

    public function aprobar(User $user): JsonResponse
    {
        $username = $user->username;

        if ($username === null || $username === '') {
            $numericCi = preg_replace('/\D/', '', $user->ci) ?? '';
            $username = $numericCi === ''
                ? 'usuario'.Str::lower(Str::random(8))
                : 'usuario'.$numericCi;
        }

        if (User::query()
            ->where('username', $username)
            ->where('id', '!=', $user->id)
            ->exists()) {
            $username .= Str::lower(Str::random(4));
        }

        $password = (string) config('tupeji.default_password');

        $user->fill([
            'username' => $username,
            'password' => $password,
            'estado' => 'aprobado',
            'approved_at' => now(),
            'motivo_rechazo' => null,
        ])->save();

        return response()->json([
            'status' => 'ok',
            'message' => 'Solicitud aprobada correctamente',
            'credentials' => [
                'username' => $username,
                'password' => $password,
            ],
            'data' => new UserResource($user),
        ]);
    }

    public function rechazar(Request $request, User $user): JsonResponse
    {
        $motivo = $request->input('motivo');
        $defaultMotivo = 'No cumple con los requisitos de registro';

        $user->fill([
            'estado' => 'rechazado',
            'motivo_rechazo' => is_string($motivo) && $motivo !== '' ? $motivo : $defaultMotivo,
        ])->save();

        return response()->json([
            'status' => 'ok',
            'message' => 'Solicitud rechazada correctamente',
            'data' => new UserResource($user),
        ]);
    }
}
