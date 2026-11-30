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
        'telefones' => 'array',
        'estado' => 'array',
        'ativo' => 'boolean',
        'prevenir_duplicidade' => 'boolean',
        'sistema' => 'boolean',
    ];

    protected static function booted(): void
    {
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
