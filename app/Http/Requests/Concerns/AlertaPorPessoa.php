<?php

namespace App\Http\Requests\Concerns;

/** Alvo (CPF/CNS) e telefones avulsos dos alertas: guardados só com dígitos. */
trait AlertaPorPessoa
{
    public const MODULOS_COM_ALVO = ['acesso', 'cidadao'];

    protected function prepareForValidation(): void
    {
        $dados = [];
        if ($this->has('alvo_documento')) {
            $alvo = preg_replace('/\D+/', '', (string) $this->input('alvo_documento'));
            $dados['alvo_documento'] = $alvo === '' ? null : $alvo;
        }
        if (is_array($this->input('telefones'))) {
            $dados['telefones'] = array_values(array_filter(
                array_map(fn ($t) => preg_replace('/\D+/', '', (string) $t), $this->input('telefones')),
                fn ($t) => $t !== ''
            ));
        }
        $this->merge($dados);
    }

    protected function regrasAlvoETelefones(bool $criando): array
    {
        $alvo = ['nullable', 'regex:/^(\d{11}|\d{15})$/'];
        if ($criando) {
            array_unshift($alvo, 'required_if:modulo,'.implode(',', self::MODULOS_COM_ALVO));
        }

        return [
            'alvo_documento' => $alvo,
            'telefones' => 'nullable|array|max:10',
            'telefones.*' => ['string', 'regex:/^\d{10,13}$/'],
        ];
    }
}
