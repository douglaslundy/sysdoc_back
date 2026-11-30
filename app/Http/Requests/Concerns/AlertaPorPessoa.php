<?php

namespace App\Http\Requests\Concerns;

/** Alvo (CPF/CNS) e telefones avulsos dos alertas: guardados só com dígitos. */
trait AlertaPorPessoa
{
    public const MODULOS_COM_ALVO = ['acesso', 'cidadao', 'esus'];

    protected function prepareForValidation(): void
    {
        $dados = [];
        if ($this->has('alvo_documento')) {
            $alvo = preg_replace('/\D+/', '', (string) $this->input('alvo_documento'));
            $dados['alvo_documento'] = $alvo === '' ? null : $alvo;
        }
        if (is_array($this->input('telefones'))) {
            $dados['telefones'] = array_values(array_filter(
                array_map(fn ($t) => self::telefoneSem55((string) $t), $this->input('telefones')),
                fn ($t) => $t !== ''
            ));
        }
        if (is_array($this->input('gatilhos'))) {
            $dados['gatilhos'] = array_values(array_unique(array_filter(array_map('strval', $this->input('gatilhos')))));
            if ($dados['gatilhos']) {
                $dados['gatilho'] = $dados['gatilhos'][0]; // 1ª ação vira o gatilho principal
            }
        }
        $this->merge($dados);
    }

    /** Só dígitos e sem o 55 do Brasil: o envio (WhatsappEvolutionService) põe o 55 de volta. */
    public static function telefoneSem55(string $telefone): string
    {
        $digitos = preg_replace('/\D+/', '', $telefone);

        return preg_match('/^55\d{10,11}$/', $digitos) ? substr($digitos, 2) : $digitos;
    }

    /** Edição: trocar o módulo para um de pessoa (ou apagar o alvo) sem CPF/CNS faria o alerta valer para qualquer pessoa. */
    protected function exigirAlvoNaEdicao(\Illuminate\Validation\Validator $validator, ?\App\Models\ProtocolAlert $alerta): void
    {
        if (! $alerta || $alerta->sistema) {
            return;
        }
        $modulo = (string) $this->input('modulo', $alerta->modulo);
        $alvo = $this->has('alvo_documento') ? $this->input('alvo_documento') : $alerta->alvo_documento;
        if (in_array($modulo, self::MODULOS_COM_ALVO, true) && ! $alvo) {
            $validator->errors()->add('alvo_documento', 'Informe o CPF ou cartão SUS da pessoa monitorada.');
        }
    }

    protected function regrasAlvoETelefones(bool $criando): array
    {
        $alvo = ['nullable', 'regex:/^(\d{11}|\d{15})$/'];
        if ($criando) {
            array_unshift($alvo, 'required_if:modulo,'.implode(',', self::MODULOS_COM_ALVO));
        }

        // Alerta e-SUS é agendado: frequência fechada e horário do dia.
        $frequencia = $this->input('modulo') === 'esus'
            ? [$criando ? 'required' : 'sometimes', 'in:diaria,semanal,mensal']
            : ['nullable', 'string', 'max:60'];

        return [
            'frequencia' => $frequencia,
            'horario' => ['nullable', 'date_format:H:i'],
            'alvo_documento' => $alvo,
            'gatilhos' => 'nullable|array|min:1|max:30',
            'gatilhos.*' => 'string|max:80',
            'telefones' => 'nullable|array|max:10',
            'telefones.*' => ['string', 'regex:/^\d{10,13}$/'],
        ];
    }
}
