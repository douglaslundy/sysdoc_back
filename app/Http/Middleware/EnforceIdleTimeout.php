<?php

namespace App\Http\Middleware;

use App\Models\PersonalAccessToken;
use App\Models\SessionConfig;
use Closure;
use Illuminate\Http\Request;

/**
 * Derruba a sessao sem atividade real por mais que o limite configurado (SessionConfig).
 * A atividade vem do heartbeat do front (POST /session/activity), nao das demais requisicoes.
 */
class EnforceIdleTimeout
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $last = $token->last_activity_at ?? $token->created_at;

            if ($last && $last->lt(now()->subMinutes(SessionConfig::idleMinutes()))) {
                $token->delete();

                return response()->json([
                    'message' => 'Sessão expirada por inatividade.',
                    'code' => 'session_expired',
                ], 401);
            }
        }

        return $next($request);
    }
}
