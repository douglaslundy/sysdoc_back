<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use App\Services\SystemAlertService;

class ProtocolAlert extends Model
{
    use HasFactory;

    protected $table = 'protocol_alerts';

    protected $fillable = [
        'nome',
        'descricao',
        'modulo',
        'gatilho',
        'gatilhos',
        'condicoes',
        'canais',
        'destinatarios',
        'template',
        'assunto',
        'ativo',
        'frequencia',
        'prevenir_duplicidade',
        'alvo_documento',
        'telefones',
        'horario',
        'estado',
    ];

    protected $casts = [
        'condicoes' => 'array',
        'canais' => 'array',
        'destinatarios' => 'array',
        'gatilhos' => 'array',
        'telefones' => 'array',
        'estado' => 'array',
        'ativo' => 'boolean',
        'prevenir_duplicidade' => 'boolean',
        'sistema' => 'boolean',
    ];

    /** Módulos em que um alerta pode ter várias ações (gatilhos). */
    public const MODULOS_MULTIGATILHO = ['cidadao', 'esus'];

    /** @return list<string> */
    public function listaGatilhos(): array
    {
        return array_values(array_unique(array_filter((array) ($this->gatilhos ?: [$this->gatilho]))));
    }

    protected static function booted(): void
    {
        // `gatilho` = 1ª ação da lista (listagem e alertas antigos); fora dos módulos multigatilho a lista fica vazia.
        static::saving(function (ProtocolAlert $alerta): void {
            if (! in_array($alerta->modulo, self::MODULOS_MULTIGATILHO, true)) {
                $alerta->gatilhos = null;

                return;
            }
            $lista = $alerta->isDirty('gatilho') && ! $alerta->isDirty('gatilhos') ? [$alerta->gatilho] : $alerta->listaGatilhos();
            $alerta->gatilhos = $lista;
            $alerta->gatilho = $lista[0] ?? $alerta->gatilho;
        });

        // Envio consulta um cache "módulo tem alerta ativo?": qualquer mudança no alerta limpa o módulo antigo e o novo.
        $limpar = function (ProtocolAlert $alerta): void {
            foreach (array_unique(array_filter([$alerta->modulo, $alerta->getOriginal('modulo')])) as $modulo) {
                Cache::forget(SystemAlertService::chaveCache((string) $modulo));
            }
        };
        static::saved($limpar);
        static::deleted($limpar);
    }
}
