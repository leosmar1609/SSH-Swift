<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Conta de cliente só abre o que está nesta lista (Consulta de JSONs e os
 * formatadores). Qualquer outra rota — inclusive as que forem criadas no
 * futuro — volta para a Consulta (ou 403 em chamadas JSON).
 */
class EnsureStaff
{
    private const CLIENT_ROUTES = [
        'clientjson.index',
        'clientjson.call',
        'jsonformatter.index',
        'xmlformatter.index',
        'ping',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->is_client && ! in_array($request->route()?->getName(), self::CLIENT_ROUTES, true)) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Acesso não permitido para este usuário.'], 403);
            }

            return redirect()->route('clientjson.index');
        }

        return $next($request);
    }
}
