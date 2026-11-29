<?php

namespace App\Http\Requests;

use App\Models\PainelPublicoLado;
use App\Models\PainelPublicoMidia;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePainelPublicoMidiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $base = [
            'lado' => ['required', Rule::in(PainelPublicoLado::LADOS)],
            'tipo' => ['required', Rule::in(['youtube', 'video', 'imagem'])],
            'duracao_s' => 'sometimes|integer|min:3|max:600',
        ];

        return $base + match ($this->input('tipo')) {
            'youtube' => [
                'url' => ['required', 'string', 'max:500', function (string $campo, $valor, Closure $falha) {
                    if (! is_string($valor) || PainelPublicoMidia::youtubeId($valor) === null) {
                        $falha('Informe um link https do YouTube (watch, shorts, embed ou youtu.be).');
                    }
                }],
                'arquivo' => 'prohibited',
            ],
            // 204800 KB = 200 MB
            'video' => [
                'arquivo' => 'required|file|mimes:mp4,webm|max:204800',
                'url' => 'prohibited',
            ],
            // imagem: arquivo enviado (até 10 MB) OU link https, nunca os dois
            'imagem' => [
                'arquivo' => 'required_without:url|prohibits:url|file|mimes:jpg,jpeg,png,webp|max:10240',
                'url' => ['required_without:arquivo', 'string', 'max:500', 'regex:#^https://[^/\s]+#i'],
            ],
            default => [],
        };
    }
}
