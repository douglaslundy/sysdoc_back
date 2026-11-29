<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrdenarPainelPublicoMidiasRequest;
use App\Http\Requests\StorePainelPublicoMidiaRequest;
use App\Http\Requests\UpdatePainelPublicoLadoRequest;
use App\Http\Requests\UpdatePainelPublicoMidiaRequest;
use App\Models\PainelPublicoLado;
use App\Models\PainelPublicoMidia;
use Illuminate\Support\Facades\DB;

/** Admin da programação de mídia do Painel PSF (rotas sob o middleware admin). */
class PainelPublicoMidiaController extends Controller
{
    /** Os dois lados com todas as mídias, inclusive as desativadas. */
    public function lados()
    {
        return response()->json(PainelPublicoLado::paraPublico(false));
    }

    public function atualizarLado(UpdatePainelPublicoLadoRequest $request, string $lado)
    {
        $registro = PainelPublicoLado::doLado($lado);
        $registro->update($request->validated());

        return response()->json($registro->resumo());
    }

    public function store(StorePainelPublicoMidiaRequest $request)
    {
        $dados = $request->safe()->only(['lado', 'tipo', 'duracao_s']);

        if ($dados['tipo'] === 'youtube') {
            $dados['url'] = PainelPublicoMidia::youtubeId($request->input('url'));
        } elseif ($request->hasFile('arquivo')) {
            $dados['arquivo'] = $request->file('arquivo')->store('painel-midias', PainelPublicoMidia::DISCO);
        } else {
            $dados['url'] = $request->input('url');
        }

        $dados['ordem'] = (int) PainelPublicoMidia::query()->where('lado', $dados['lado'])->max('ordem') + 1;

        return response()->json(PainelPublicoMidia::create($dados)->refresh()->paraPublico(), 201);
    }

    public function update(UpdatePainelPublicoMidiaRequest $request, PainelPublicoMidia $midia)
    {
        $midia->update($request->validated());

        return response()->json($midia->paraPublico());
    }

    public function destroy(PainelPublicoMidia $midia)
    {
        $midia->delete();

        return response()->noContent();
    }

    public function ordenar(OrdenarPainelPublicoMidiasRequest $request)
    {
        DB::transaction(function () use ($request) {
            foreach (array_values($request->input('ids')) as $posicao => $id) {
                PainelPublicoMidia::query()->whereKey($id)->update(['ordem' => $posicao + 1]);
            }
        });

        return response()->json(PainelPublicoLado::doLado($request->input('lado'))->resumo()['midias']);
    }
}
