<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminToken
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $providedToken = (string) $request->header('X-Admin-Token', '');
        $expectedToken = (string) config('tupeji.admin_token');

        if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'status' => 'error',
                'message' => 'Token de administrador inválido',
                'code' => 'invalid_admin_token',
            ], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}
