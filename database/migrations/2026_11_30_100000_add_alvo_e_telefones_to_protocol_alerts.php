<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocol_alerts', function (Blueprint $table) {
            if (! Schema::hasColumn('protocol_alerts', 'alvo_documento')) {
                // CPF (11) ou CNS (15) da pessoa monitorada, só dígitos.
                $table->string('alvo_documento', 15)->nullable()->after('destinatarios');
            }
            if (! Schema::hasColumn('protocol_alerts', 'telefones')) {
                // Números de WhatsApp avulsos que recebem o alerta.
                $table->json('telefones')->nullable()->after('alvo_documento');
            }
        });

        // Alertas pedidos pelo administrador em 2026-11-30.
        $agora = now();
        $alertas = [
            ['nome' => 'Login do usuário 08449222699', 'modulo' => 'acesso', 'gatilho' => 'usuario_login'],
            ['nome' => 'Cidadão 08449222699 — Visualizar cadastro', 'modulo' => 'cidadao', 'gatilho' => 'cidadao_visualizado'],
        ];
        foreach ($alertas as $a) {
            if (DB::table('protocol_alerts')->where('nome', $a['nome'])->exists()) {
                continue;
            }
            DB::table('protocol_alerts')->insert([
                ...$a,
                'canais' => json_encode(['whatsapp']),
                'destinatarios' => json_encode([]),
                'condicoes' => json_encode([]),
                'alvo_documento' => '08449222699',
                'telefones' => json_encode(['35984297193']),
                'ativo' => true,
                'prevenir_duplicidade' => false,
                'created_at' => $agora,
                'updated_at' => $agora,
            ]);
        }
        // Insert direto não passa pelo model: limpa o cache "módulo tem alerta ativo?".
        foreach (['acesso', 'cidadao'] as $modulo) {
            Cache::forget("alertas_ativos:{$modulo}");
        }
    }

    public function down(): void
    {
        DB::table('protocol_alerts')->whereIn('nome', [
            'Login do usuário 08449222699',
            'Cidadão 08449222699 — Visualizar cadastro',
        ])->delete();

        Schema::table('protocol_alerts', function (Blueprint $table) {
            foreach (['telefones', 'alvo_documento'] as $coluna) {
                if (Schema::hasColumn('protocol_alerts', $coluna)) {
                    $table->dropColumn($coluna);
                }
            }
        });
    }
};
