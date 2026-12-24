<?php

namespace App\Services;

use App\Models\AppCredential;

final class AppCredentialStore
{
    /**
     * @return array{username: string, password: string, updated_at: string|null}
     */
    public static function forApp(string $app): array
    {
        $credential = AppCredential::query()->where('app', strtoupper($app))->first();

        return [
            'username' => trim((string) ($credential?->username ?? '')),
            'password' => (string) ($credential?->password ?? ''),
            'updated_at' => $credential?->updated_at?->toISOString(),
        ];
    }
}
