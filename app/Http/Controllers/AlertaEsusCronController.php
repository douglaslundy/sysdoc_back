<?php

namespace App\Http\Controllers;

use App\Services\Alertas\VarreduraEsus;
use App\Services\SystemAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Webhook do cron do cPanel: roda a varredura dos alertas do e-SUS. Protegido pela chave ALERTAS_CRON_CHAVE. */
class AlertaEsusCronController extends Controller
{
    public function __invoke(Request $request, VarreduraEsus $varredura): JsonResponse
    {
        $chave = (string) config('services.alertas_cron.chave');
        if ($chave === '') {
            return response()->json(['message' => 'Não encontrado.'], 404);
        }
        if (! hash_equals($chave, (string) $request->query('chave', ''))) {
            return response()->json(['message' => 'Chave inválida.'], 403);
        }

        // Portão: sem alerta e-SUS ativo (admin desativou), responde na hora sem tocar banco nem e-SUS.
        if (! SystemAlertService::moduloTemAlertaAtivo('esus')) {
            return response()->json(['portao' => 'fechado', 'rodados' => 0, 'enviados' => 0]);
        }

        @set_time_limit(300);

        return response()->json(['portao' => 'aberto', ...$varredura->executar()]);
    }
}
