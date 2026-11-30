<?php

namespace App\Services\Alertas;

use App\Models\ProtocolAlert;
use App\Services\SystemAlertService;
use App\Services\WhatsappEvolutionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Alertas do módulo "esus": a cada chamada (webhook do cron do cPanel ou `alertas:esus`), roda os alertas
 * na vez e manda UMA mensagem-resumo com os serviços novos do cidadão desde a última varredura.
 * Marca d'água = maior id visto por tabela (a carga do e-SUS traz atendimentos atrasados; data não serve).
 */
class VarreduraEsus
{
    public const LIMITE_LINHAS = 20;

    public function __construct(
        private readonly FonteEsus $fonte,
        private readonly WhatsappEvolutionService $whatsapp,
    ) {
    }

    /** @return array{rodados: int, enviados: int} */
    public function executar(): array
    {
        $resultado = ['rodados' => 0, 'enviados' => 0];
        // Mesmo portão do webhook (vale também para o comando artisan): nenhum alerta ativo, nada a fazer.
        if (! SystemAlertService::moduloTemAlertaAtivo('esus')) {
            return $resultado;
        }
        $trava = Cache::lock('alertas:esus', 600);
        if (! $trava->get()) {
            return $resultado; // outra chamada ainda está rodando
        }

        try {
            $agora = now();
            $alertas = ProtocolAlert::query()->where('ativo', true)->where('modulo', 'esus')->orderBy('id')->get();
            foreach ($alertas as $alerta) {
                if (! $alerta->alvo_documento || ! array_filter((array) $alerta->telefones) || ! $this->naVez($alerta, $agora)) {
                    continue;
                }
                try {
                    $resultado['enviados'] += $this->rodar($alerta, $agora) ? 1 : 0;
                    $resultado['rodados']++;
                } catch (\Throwable $e) {
                    report($e); // e-SUS fora do ar: marca não avança, tenta na próxima chamada
                }
            }
        } finally {
            $trava->release();
        }

        return $resultado;
    }

    public function naVez(ProtocolAlert $alerta, Carbon $agora): bool
    {
        [$hora, $minuto] = array_map('intval', explode(':', $alerta->horario ?: '07:00') + [1 => 0]);
        if ($agora->copy()->setTime($hora, $minuto)->gt($agora)) {
            return false;
        }

        $ultima = ($alerta->estado['ultima_execucao'] ?? null) ? Carbon::parse($alerta->estado['ultima_execucao']) : null;
        if (! $ultima) {
            return true;
        }

        return match ($alerta->frequencia) {
            'semanal' => $ultima->copy()->startOfDay()->addDays(7)->lte($agora),
            'mensal' => $ultima->format('Y-m') !== $agora->format('Y-m'),
            default => ! $ultima->isSameDay($agora),
        };
    }

    /** @return bool se enviou mensagem */
    private function rodar(ProtocolAlert $alerta, Carbon $agora): bool
    {
        // Várias ações no mesmo alerta: une as fontes; cada registro passa se alguma ação que lê a fonte dele aceitar.
        $regras = array_values(array_filter(array_map(
            fn (string $g) => config("alert_catalog.esus_gatilhos.{$g}"),
            $alerta->listaGatilhos()
        )));
        if (! $regras) {
            return false;
        }
        $fontes = array_values(array_unique(array_merge(...array_column($regras, 'fontes'))));
        $estado = (array) $alerta->estado;
        $marcas = (array) ($estado['marcas'] ?? []);

        // 1ª execução (ou fonte nova): só marca o ponto de partida, sem mandar o histórico.
        $semMarca = array_values(array_diff($fontes, array_keys($marcas)));
        if ($semMarca) {
            $marcas = $this->fonte->maximos($semMarca) + $marcas;
        }

        $enviou = false;
        $comMarcaAntiga = array_values(array_diff($fontes, $semMarca));
        $cidadao = $comMarcaAntiga ? $this->fonte->cidadao((string) $alerta->alvo_documento) : null;
        if ($cidadao && $cidadao['ids']) {
            $novos = $this->fonte->novos($cidadao['ids'], $comMarcaAntiga, $marcas);
            $linhas = [];
            foreach ($novos as $fonte => $registros) {
                foreach ($registros as $r) {
                    $marcas[$fonte] = max((int) ($marcas[$fonte] ?? 0), (int) $r['id']);
                    $aceita = collect($regras)->contains(fn ($regra) => in_array($fonte, $regra['fontes'], true)
                        && $this->aceitaCbo($regra, (string) ($r['cbo'] ?? '')));
                    if ($aceita) {
                        $linhas[] = $r;
                    }
                }
            }
            if ($linhas) {
                $this->enviar($alerta, $cidadao['nome'], $linhas);
                $enviou = true;
            }
        }

        $alerta->forceFill(['estado' => ['ultima_execucao' => $agora->toIso8601String(), 'marcas' => $marcas]])->saveQuietly();

        return $enviou;
    }

    private function aceitaCbo(array $regra, string $cbo): bool
    {
        $comeca = fn (array $prefixos) => collect($prefixos)->contains(fn ($p) => str_starts_with($cbo, $p));
        if (isset($regra['cbo'])) {
            return $comeca($regra['cbo']);
        }
        if (isset($regra['cbo_exceto'])) {
            return ! $comeca($regra['cbo_exceto']);
        }

        return true;
    }

    private function enviar(ProtocolAlert $alerta, string $nome, array $linhas): void
    {
        usort($linhas, fn ($a, $b) => [$a['data'], $a['id']] <=> [$b['data'], $b['id']]);
        $total = count($linhas);
        $texto = ["Alerta SysDoc e-SUS: {$nome} teve {$total} novo(s) registro(s):"];
        foreach (array_slice($linhas, 0, self::LIMITE_LINHAS) as $r) {
            $texto[] = '- '.Carbon::parse($r['data'])->format('d/m/Y').' '.$r['descricao'];
        }
        if ($total > self::LIMITE_LINHAS) {
            $texto[] = '+'.($total - self::LIMITE_LINHAS).' registro(s).';
        }
        $mensagem = implode("\n", $texto);

        foreach (array_filter((array) $alerta->telefones) as $telefone) {
            $this->whatsapp->sendTextToNumber((string) $telefone, $mensagem, ['origem' => 'esus:'.implode(',', $alerta->listaGatilhos()), 'alerta_id' => $alerta->id]);
        }
    }
}
