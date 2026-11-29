<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePainelPublicoMidiaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'duracao_s' => 'sometimes|integer|min:3|max:600',
            'ativo' => 'sometimes|boolean',
        ];
    }
}
