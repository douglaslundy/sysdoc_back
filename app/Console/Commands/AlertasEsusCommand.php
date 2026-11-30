<?php

namespace App\Console\Commands;

use App\Services\Alertas\VarreduraEsus;
use Illuminate\Console\Command;

class AlertasEsusCommand extends Command
{
    protected $signature = 'alertas:esus';

    protected $description = 'Roda os alertas de novos serviços do cidadão no e-SUS (mesma rotina do webhook /api/cron/alertas-esus).';

    public function handle(VarreduraEsus $varredura): int
    {
        $r = $varredura->executar();
        $this->info("Alertas rodados: {$r['rodados']}; mensagens enviadas: {$r['enviados']}.");

        return self::SUCCESS;
    }
}
