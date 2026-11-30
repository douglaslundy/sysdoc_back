<?php

namespace App\Services\Alertas;

use App\Http\Controllers\MonitorApsBaseController;

/**
 * Leitura real no PostgreSQL do e-SUS PEC (somente SELECT), pelas tabelas de fatos já usadas no Monitor APS.
 * Conexão e checagem de tabela/coluna reaproveitadas do MonitorApsBaseController (mesma configuração da tela Monitor APS).
 */
class FonteEsusPec implements FonteEsus
{
    /** fonte => [tabelas candidatas, coluna(s) de CBO, descrição] */
    private const FONTES = [
        'atendimento' => [['tb_fat_atendimento_individual'], ['co_dim_cbo_1', 'co_dim_cbo'], 'Atendimento individual'],
        'visita' => [['tb_fat_visita_domiciliar'], ['co_dim_cbo', 'co_dim_cbo_1'], 'Visita domiciliar'],
        'odonto' => [['tb_fat_atendimento_odonto'], ['co_dim_cbo_1', 'co_dim_cbo'], 'Atendimento odontológico'],
        'vacina' => [['tb_fat_vacinacao'], ['co_dim_cbo', 'co_dim_cbo_1'], 'Vacinação'],
        'procedimento' => [['tb_fat_atd_ind_procedimentos', 'tb_fat_proced_atend'], ['co_dim_cbo_1', 'co_dim_cbo'], 'Procedimento'],
        'atividade_coletiva' => [['tb_fat_atividade_coletiva_part', 'tb_fat_atvdd_coletiva_part'], ['co_dim_cbo', 'co_dim_cbo_1'], 'Atividade coletiva'],
        'cadastro' => [['tb_fat_cad_individual'], ['co_dim_cbo', 'co_dim_cbo_1'], 'Cadastro individual atualizado'],
    ];

    private ?object $base = null;

    /** Ponte para os helpers protegidos do Monitor APS. */
    private function base(): object
    {
        return $this->base ??= new class extends MonitorApsBaseController
        {
            public function conexao() { return $this->db(); }

            public function tabela(string $t): bool { return $this->hasTable($t); }

            public function coluna(string $t, array $c): ?string { return $this->firstExistingColumn($t, $c); }
        };
    }

    public function cidadao(string $documento): ?array
    {
        $doc = preg_replace('/\D+/', '', $documento);
        $linhas = $this->base()->conexao()->select(
            'SELECT co_seq_fat_cidadao_pec AS id, no_cidadao AS nome FROM tb_fat_cidadao_pec WHERE nu_cpf_cidadao = ? OR nu_cns = ?',
            [$doc, $doc]
        );
        if (! $linhas) {
            return null;
        }

        return ['ids' => array_map(fn ($l) => (int) $l->id, $linhas), 'nome' => (string) $linhas[0]->nome];
    }

    public function maximos(array $fontes): array
    {
        $max = [];
        foreach ($fontes as $fonte) {
            $info = $this->tabelaDa($fonte);
            $max[$fonte] = $info ? (int) ($this->base()->conexao()->selectOne("SELECT MAX({$info['pk']}) AS m FROM {$info['tabela']}")->m ?? 0) : 0;
        }

        return $max;
    }

    public function novos(array $ids, array $fontes, array $marcas): array
    {
        $saida = [];
        $marcadores = implode(',', array_fill(0, count($ids), '?'));
        foreach ($fontes as $fonte) {
            $info = $this->tabelaDa($fonte);
            if (! $info) {
                continue;
            }
            $cbo = $info['cbo'] ? "LEFT JOIN tb_dim_cbo c ON c.co_seq_dim_cbo = f.{$info['cbo']}" : '';
            $cboCampos = $info['cbo'] ? 'c.nu_cbo, c.no_cbo' : "NULL AS nu_cbo, NULL AS no_cbo";
            $linhas = $this->base()->conexao()->select("
                SELECT f.{$info['pk']} AS id, t.dt_registro AS data, {$cboCampos}
                FROM {$info['tabela']} f
                LEFT JOIN tb_dim_tempo t ON t.co_seq_dim_tempo = f.co_dim_tempo
                {$cbo}
                WHERE f.co_fat_cidadao_pec IN ({$marcadores}) AND f.{$info['pk']} > ?
                ORDER BY f.{$info['pk']}
                LIMIT 200
            ", [...$ids, (int) ($marcas[$fonte] ?? 0)]);

            $saida[$fonte] = array_map(fn ($l) => [
                'id' => (int) $l->id,
                'data' => (string) ($l->data ?? now()->toDateString()),
                'descricao' => self::FONTES[$fonte][2].($l->no_cbo ? ' - '.mb_convert_case(mb_strtolower($l->no_cbo), MB_CASE_TITLE) : ''),
                'cbo' => (string) ($l->nu_cbo ?? ''),
            ], $linhas);
        }

        return $saida;
    }

    /** @return array{tabela: string, pk: string, cbo: ?string}|null  tabela existente, PK e coluna de CBO */
    private function tabelaDa(string $fonte): ?array
    {
        [$tabelas, $colunasCbo] = self::FONTES[$fonte] ?? [[], []];
        foreach ($tabelas as $tabela) {
            if (! $this->base()->tabela($tabela)
                || ! $this->base()->coluna($tabela, ['co_fat_cidadao_pec'])
                || ! $this->base()->coluna($tabela, ['co_dim_tempo'])) {
                continue;
            }
            $pk = $this->base()->conexao()->selectOne("
                SELECT a.attname AS col FROM pg_catalog.pg_index i
                JOIN pg_catalog.pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY(i.indkey)
                WHERE i.indrelid = ?::regclass AND i.indisprimary LIMIT 1
            ", [$tabela])?->col;
            if (! $pk || ! preg_match('/^[a-z0-9_]+$/', $pk)) {
                continue;
            }

            return ['tabela' => $tabela, 'pk' => $pk, 'cbo' => $this->base()->coluna($tabela, $colunasCbo)];
        }

        return null;
    }
}
