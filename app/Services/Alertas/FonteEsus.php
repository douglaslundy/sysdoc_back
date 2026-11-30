<?php

namespace App\Services\Alertas;

/**
 * Leitura (só SELECT) dos serviços prestados ao cidadão na base do e-SUS.
 * Fonte = grupo de tabela de fatos: atendimento, visita, odonto, vacina, procedimento, atividade_coletiva, cadastro.
 */
interface FonteEsus
{
    /** @return array{ids: int[], nome: string}|null  ids = co_seq_fat_cidadao_pec do CPF/CNS */
    public function cidadao(string $documento): ?array;

    /** @return array<string, int>  maior id atual de cada fonte (ponto de partida da 1ª execução) */
    public function maximos(array $fontes): array;

    /**
     * Registros do cidadão com id acima da marca de cada fonte.
     *
     * @return array<string, list<array{id: int, data: string, descricao: string, cbo: string}>>
     */
    public function novos(array $ids, array $fontes, array $marcas): array;
}
