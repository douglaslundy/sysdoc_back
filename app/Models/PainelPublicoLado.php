<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PainelPublicoLado extends Model
{
    public const LADOS = ['esquerda', 'direita'];

    protected $table = 'painel_publico_lados';

    protected $fillable = ['lado', 'ativo', 'tempo_ocioso_s', 'cnes', 'volume_midia', 'volume_fundo'];

    protected $casts = ['ativo' => 'boolean', 'tempo_ocioso_s' => 'integer', 'volume_midia' => 'integer', 'volume_fundo' => 'integer'];

    public static function doLado(string $lado): self
    {
        return self::query()->firstOrCreate(['lado' => $lado]);
    }

    /** Os dois lados com suas mídias em ordem; $soAtivas=false para a tela do admin. */
    public static function paraPublico(bool $soAtivas = true): array
    {
        $midias = PainelPublicoMidia::query()
            ->when($soAtivas, fn ($q) => $q->where('ativo', true))
            ->orderBy('ordem')->orderBy('id')->get()->groupBy('lado');

        $saida = [];
        foreach (self::LADOS as $lado) {
            $saida[$lado] = self::doLado($lado)->resumo($midias->get($lado, collect()));
        }

        return $saida;
    }

    public function resumo($midias = null): array
    {
        $midias ??= PainelPublicoMidia::query()->where('lado', $this->lado)->orderBy('ordem')->orderBy('id')->get();

        return [
            'ativo' => (bool) $this->ativo,
            'tempo_ocioso_s' => (int) ($this->tempo_ocioso_s ?? 30),
            'cnes' => $this->cnes,
            'volume_midia' => (int) ($this->volume_midia ?? 100),
            'volume_fundo' => (int) ($this->volume_fundo ?? 15),
            'midias' => $midias->map->paraPublico()->values()->all(),
        ];
    }
}
