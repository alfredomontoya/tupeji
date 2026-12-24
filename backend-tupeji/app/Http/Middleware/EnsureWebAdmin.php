<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWebAdmin
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null || ! $user->isAdmin()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'code' => 'forbidden',
                    'message' => 'Acceso restringido a administradores',
                ], Response::HTTP_FORBIDDEN);
            }

            return redirect()->route('web.login')->withErrors([
                'acceso' => 'Solo los usuarios con rol admin pueden ingresar al panel.',
            ]);
        }

        return $next($request);
    }
}
