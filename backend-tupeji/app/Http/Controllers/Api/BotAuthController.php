<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\TelegramLink;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response as Status;

class BotAuthController extends Controller
{
    public function link(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
            'chat_id' => ['nullable', 'integer'],
            'telegram_username' => ['nullable', 'string', 'max:100'],
            'username' => ['required', 'string', 'max:80'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $user = User::query()->where('username', $validated['username'])->first();

        if ($user === null || ! Hash::check($validated['password'], (string) $user->password)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Usuario o contrasena incorrectos',
                'code' => 'invalid_credentials',
            ], Status::HTTP_UNAUTHORIZED);
        }

        if ($user->estado !== 'aprobado') {
            return response()->json([
                'status' => 'error',
                'message' => 'Tu cuenta no esta aprobada',
                'code' => 'not_approved',
                'estado' => $user->estado,
            ], Status::HTTP_FORBIDDEN);
        }

        $link = TelegramLink::query()->updateOrCreate(
            ['telegram_user_id' => $validated['telegram_user_id']],
            [
                'user_id' => $user->id,
                'chat_id' => $validated['chat_id'] ?? null,
                'telegram_username' => $validated['telegram_username'] ?? null,
                'status' => 'active',
                'linked_at' => now(),
                'last_seen_at' => now(),
            ],
        );

        return response()->json([
            'status' => 'ok',
            'linked' => true,
            'user' => new UserResource($user),
            'telegram_user_id' => $link->telegram_user_id,
        ]);
    }

    public function unlink(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
        ]);

        $link = TelegramLink::query()->where('telegram_user_id', $validated['telegram_user_id'])->first();

        if ($link !== null) {
            $link->status = 'revoked';
            $link->last_seen_at = now();
            $link->save();
        }

        return response()->json([
            'status' => 'ok',
            'linked' => false,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'telegram_user_id' => ['required', 'integer', 'min:1'],
        ]);

        $link = TelegramLink::query()
            ->with('user')
            ->where('telegram_user_id', $validated['telegram_user_id'])
            ->first();

        if ($link === null || ! $link->isActiveForApprovedUser()) {
            return response()->json([
                'status' => 'ok',
                'linked' => false,
                'approved' => false,
            ]);
        }

        $link->last_seen_at = now();
        $link->save();

        /** @var User $user */
        $user = $link->user;

        return response()->json([
            'status' => 'ok',
            'linked' => true,
            'approved' => true,
            'roles' => $user->roleSlugs(),
            'is_admin' => $user->isAdmin(),
            'user' => new UserResource($user),
        ]);
    }
}
