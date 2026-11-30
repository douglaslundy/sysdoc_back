<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('protocol_alerts', function (Blueprint $table) {
            if (! Schema::hasColumn('protocol_alerts', 'horario')) {
                // Alerta agendado (e-SUS): hora mínima do dia para rodar (HH:MM).
                $table->string('horario', 5)->nullable()->after('frequencia');
            }
            if (! Schema::hasColumn('protocol_alerts', 'estado')) {
                // Varredura e-SUS: última execução e maior id já visto por fonte.
                $table->json('estado')->nullable()->after('telefones');
            }
        });
    }

    public function down(): void
    {
        Schema::table('protocol_alerts', function (Blueprint $table) {
            foreach (['estado', 'horario'] as $coluna) {
                if (Schema::hasColumn('protocol_alerts', $coluna)) {
                    $table->dropColumn($coluna);
                }
            }
        });
    }
};
