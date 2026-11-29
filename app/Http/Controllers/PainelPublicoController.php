<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdatePainelPublicoRequest;
use App\Models\PainelPublicoConfig;
use App\Models\PainelPublicoLado;

class PainelPublicoController extends Controller
{
    private const CAMPOS = ['pagina_url', 'esquerda_url', 'direita_url', 'largura_esquerda'];

    /** Leitura pública (sem login) e gravação só do admin; mesma resposta nos dois casos. */
    public function show()
    {
        return response()->json($this->resposta(PainelPublicoConfig::atual()));
    }

    public function update(UpdatePainelPublicoRequest $request)
    {
        $config = PainelPublicoConfig::atual();
        $config->update($request->validated());

        return response()->json($this->resposta($config));
    }

    private function resposta(PainelPublicoConfig $config): array
    {
        return array_merge($config->only(self::CAMPOS), ['lados' => PainelPublicoLado::paraPublico()]);
    }
}
