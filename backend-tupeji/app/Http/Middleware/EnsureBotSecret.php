<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureBotSecret
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $provided = (string) $request->header('X-Bot-Secret', '');
        $expected = (string) config('tupeji.bot_api_secret');

        if ($expected === '' || $provided === '' || ! hash_equals($expected, $provided)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token de bot invalido',
                'code' => 'invalid_bot_secret',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
