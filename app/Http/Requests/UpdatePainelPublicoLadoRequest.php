<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePainelPublicoLadoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ativo' => 'required|boolean',
            'tempo_ocioso_s' => 'required|integer|min:5|max:600',
            'cnes' => ['nullable', 'string', 'regex:/^\d{7}$/'],
        ];
    }
}
