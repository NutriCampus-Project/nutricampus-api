<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if (! $usuario) {
            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => 'No autenticado. Debe iniciar sesión con un token válido.',
            ], 401);
        }

        if (! in_array($usuario->rol, $roles, true)) {
            $rolesEsperados = implode('/', $roles);

            return response()->json([
                'estado' => 'ERROR',
                'mensaje' => "Acceso denegado: solo el rol {$rolesEsperados} puede realizar esta operación.",
            ], 403);
        }

        return $next($request);
    }
}
