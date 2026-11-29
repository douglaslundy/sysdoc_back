<?php

namespace App\Http\Requests;

use App\Models\PainelPublicoLado;
use App\Models\PainelPublicoMidia;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class OrdenarPainelPublicoMidiasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'lado' => ['required', Rule::in(PainelPublicoLado::LADOS)],
            'ids' => 'required|array',
            'ids.*' => 'integer|distinct',
        ];
    }

    /** A nova ordem precisa ter exatamente todas as mídias do lado, nem mais nem menos. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $doLado = PainelPublicoMidia::query()->where('lado', $this->input('lado'))->pluck('id')->sort()->values()->all();
            $enviados = collect($this->input('ids'))->map(fn ($id) => (int) $id)->sort()->values()->all();
            if ($doLado !== $enviados) {
                $validator->errors()->add('ids', 'A ordem precisa conter todas as mídias deste lado.');
            }
        }];
    }
}
