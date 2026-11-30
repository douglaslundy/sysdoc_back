<?php

namespace App\Support;

use App\Models\Client;
use App\Services\SystemAlertService;

/**
 * Alerta "cidadao" (tela Alertas): cada ação com o cidadão chama esta linha só no caminho de sucesso.
 * Quem filtra pelo CPF/CNS monitorado e envia é o SystemAlertService, depois da resposta.
 */
class AlertaCidadao
{
    public static function disparar(string $gatilho, Client|int|string|null $cliente): void
    {
        $cliente = $cliente instanceof Client ? $cliente : ($cliente ? Client::find((int) $cliente) : null);
        if (! $cliente) {
            return;
        }

        app(SystemAlertService::class)->dispatch('cidadao', $gatilho, [
            'cidadao' => $cliente,
            'actor' => auth()->user(),
            'ip' => request()->ip(),
        ]);
    }
}
