<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Botão "Avisar motoristas": a data mostrada no botão vem junto e precisa ser a de amanhã no servidor. */
class AvisarMotoristasRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data' => ['nullable', 'date_format:Y-m-d', 'in:'.now()->addDay()->toDateString()],
            'previa' => ['nullable', 'boolean'],
            'driver_id' => ['nullable', 'integer'],
        ];
    }

    public function messages(): array
    {
        return [
            'data.in' => 'A data do botão não é mais a de amanhã. Recarregue a página e confira antes de enviar.',
        ];
    }
}
