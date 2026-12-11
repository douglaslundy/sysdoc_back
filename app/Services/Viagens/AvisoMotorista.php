<?php

namespace App\Services\Viagens;

use App\Models\Trip;
use App\Models\User;
use App\Services\WhatsappEvolutionService;
use App\Support\AfterResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Mensagens de WhatsApp ao motorista sobre as viagens dele.
 * Formato pedido pelo usuário: blocos separados por linha em branco, data e *NOME* em negrito,
 * nome/rota/placa em maiúsculas; "viagem" no singular quando é uma só.
 * Viagem avisada = trips.aviso_motorista_id igual ao driver_id (ver Trip::motoristaAvisado()).
 */
class AvisoMotorista
{
    public const ORIGEM = 'viagens:avisar_motoristas';

    /** Campos que, mudados numa viagem já avisada, geram "viagem alterada" ao motorista. */
    private const CAMPOS_DA_MENSAGEM = ['departure_date', 'departure_time', 'route_id', 'vehicle_id'];

    public function __construct(private readonly WhatsappEvolutionService $whatsapp)
    {
    }

    /** Lista do dia (botão "Avisar motoristas"): todas as viagens do motorista na data. */
    public function enviarListaDoDia(User $motorista, Collection $viagens, Carbon $dia): bool
    {
        $titulo = $viagens->count() === 1 ? 'Sua viagem de amanhã' : 'Suas viagens de amanhã';

        return $this->enviar($motorista, "SysDoc - {$titulo}, *".$dia->format('d/m/Y').'*', $viagens, true);
    }

    /** Botão da viagem: só ela, de qualquer data. */
    public function enviarViagem(Trip $viagem): bool
    {
        $viagem = $this->comContagens($viagem);

        return $this->enviar($viagem->driver, 'SysDoc - Sua viagem de *'.$this->data($viagem).'*', collect([$viagem]), true);
    }

    /**
     * Depois de salvar a edição: viagem já avisada que trocou de motorista (cancela para o antigo, avisa o novo)
     * ou mudou data/hora/rota/veículo (avisa o mesmo motorista). Viagem nunca avisada não gera nada.
     *
     * @param  array  $antes  atributos originais (getOriginal()) de antes do update
     */
    public function aposEditar(Trip $viagem, array $antes): void
    {
        $avisadoId = (int) ($antes['aviso_motorista_id'] ?? 0);
        if (! $avisadoId || $avisadoId !== (int) ($antes['driver_id'] ?? 0)) {
            return;
        }

        $trocouMotorista = (int) $viagem->driver_id !== $avisadoId;
        $mudouDados = collect(self::CAMPOS_DA_MENSAGEM)
            ->contains(fn ($campo) => (string) ($antes[$campo] ?? '') !== (string) ($viagem->getRawOriginal($campo) ?? ''));
        if (! $trocouMotorista && ! $mudouDados) {
            return;
        }

        if ($trocouMotorista) {
            // O próximo aviso é do motorista novo; sem motorista, a viagem volta a "não avisada".
            $viagem->forceFill(['aviso_motorista_id' => null, 'aviso_motorista_em' => null])->saveQuietly();
        }

        $antiga = (new Trip)->forceFill($antes)->setRelations([]);
        $viagemId = $viagem->id;
        AfterResponse::run(function () use ($trocouMotorista, $avisadoId, $antiga, $viagemId) {
            $viagem = Trip::with(['driver', 'vehicle', 'route'])->find($viagemId);
            if (! $viagem) {
                return;
            }
            if (! $trocouMotorista) {
                $this->enviar($viagem->driver, 'SysDoc - Sua viagem de *'.$this->data($viagem).'* foi *ALTERADA*. Dados novos:', collect([$this->comContagens($viagem)]), false);

                return;
            }
            if ($antigo = User::find($avisadoId)) {
                $this->enviarCancelada($antigo, $antiga->load(['vehicle', 'route']));
            }
            if ($viagem->driver) {
                $this->enviar($viagem->driver, 'SysDoc - Nova viagem para você, *'.$this->data($viagem).'*', collect([$this->comContagens($viagem)]), true);
            }
        });
    }

    /** Antes de excluir: o motorista que recebeu a viagem fica sabendo que ela foi cancelada. */
    public function aoExcluir(Trip $viagem): void
    {
        if (! $viagem->motoristaAvisado()) {
            return;
        }
        $viagem->load(['driver', 'vehicle', 'route']);
        $motorista = $viagem->driver;
        AfterResponse::run(fn () => $motorista && $this->enviarCancelada($motorista, $viagem));
    }

    private function enviarCancelada(User $motorista, Trip $viagem): void
    {
        $blocos = [
            'SysDoc - Viagem *CANCELADA* para você, *'.$this->data($viagem).'*',
            '*'.$this->maiusculo($motorista->name).'*:',
            '- '.$this->hora($viagem).' '.$this->rota($viagem),
        ];
        $this->whatsapp->sendTextToUser($motorista, implode("\n\n", $blocos), ['origem' => self::ORIGEM]);
    }

    /** Envia e, se deu certo e $marcar, grava o aviso nas viagens. */
    private function enviar(?User $motorista, string $titulo, Collection $viagens, bool $marcar): bool
    {
        if (! $motorista) {
            return false;
        }
        $blocos = [$titulo, '*'.$this->maiusculo($motorista->name).'*:'];
        foreach ($viagens as $v) {
            $blocos[] = '- '.$this->hora($v).' '.$this->rota($v);
            if ($v->vehicle?->license_plate) {
                $blocos[] = 'veículo '.$this->maiusculo($v->vehicle->license_plate);
            }
            $p = (int) $v->passageiros_count;
            $a = (int) $v->acompanhantes_count;
            $blocos[] = ($p + $a).' '.($p + $a === 1 ? 'pessoa' : 'pessoas')
                ." ({$p} ".($p === 1 ? 'passageiro' : 'passageiros')
                ." + {$a} ".($a === 1 ? 'acompanhante' : 'acompanhantes').')';
        }

        $ok = (bool) ($this->whatsapp->sendTextToUser($motorista, implode("\n\n", $blocos), ['origem' => self::ORIGEM])['ok'] ?? false);
        if ($ok && $marcar) {
            Trip::whereKey($viagens->pluck('id'))->update(['aviso_motorista_id' => $motorista->id, 'aviso_motorista_em' => now()]);
        }

        return $ok;
    }

    public static function comContagens(Trip|\Illuminate\Database\Eloquent\Builder $alvo)
    {
        $contagens = [
            'clients as passageiros_count' => fn ($q) => $q->whereNull('trip_clients.companion_of'),
            'clients as acompanhantes_count' => fn ($q) => $q->whereNotNull('trip_clients.companion_of'),
        ];

        return $alvo instanceof Trip ? $alvo->loadCount($contagens)->loadMissing(['driver', 'vehicle', 'route']) : $alvo->withCount($contagens);
    }

    private function maiusculo(?string $texto): string
    {
        return mb_strtoupper(trim((string) $texto), 'UTF-8');
    }

    private function data(Trip $viagem): string
    {
        return Carbon::parse($viagem->departure_date)->format('d/m/Y');
    }

    private function hora(Trip $viagem): string
    {
        return $viagem->departure_time ? substr((string) $viagem->departure_time, 0, 5) : '--:--';
    }

    private function rota(Trip $viagem): string
    {
        $r = $viagem->route;

        // Só o destino: a origem é sempre o próprio município.
        return $r ? $this->maiusculo("{$r->destination}/{$r->destination_state}") : 'ROTA NÃO INFORMADA';
    }
}
