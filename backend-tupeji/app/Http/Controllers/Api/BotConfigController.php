<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AppCredential;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BotConfigController extends Controller
{
    public function credentials(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'app' => ['required', 'string', 'in:RUAT,BSISA,DIPROVE'],
        ]);

        $app = strtoupper((string) $validated['app']);
        $credential = AppCredential::query()->where('app', $app)->first();

        return response()->json([
            'status' => 'ok',
            'app' => $app,
            'configured' => $credential !== null && $credential->username !== null && $credential->password !== null,
            'username' => $credential?->username,
            'password' => $credential?->password,
            'updated_at' => $credential?->updated_at?->toISOString(),
        ]);
    }
}
