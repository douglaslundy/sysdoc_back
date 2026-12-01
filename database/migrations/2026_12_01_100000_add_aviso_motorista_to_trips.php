<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quem recebeu a viagem por WhatsApp e quando. Viagem avisada = aviso_motorista_id igual ao driver_id:
 * o botão "Avisar motoristas" não reenvia, e a troca de motorista/alteração/exclusão avisa quem já recebeu.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('trips', 'aviso_motorista_id')) {
            return;
        }
        Schema::table('trips', function (Blueprint $table) {
            $table->unsignedBigInteger('aviso_motorista_id')->nullable()->after('driver_id');
            $table->timestamp('aviso_motorista_em')->nullable()->after('aviso_motorista_id');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('trips', 'aviso_motorista_id')) {
            return;
        }
        Schema::table('trips', function (Blueprint $table) {
            $table->dropColumn(['aviso_motorista_id', 'aviso_motorista_em']);
        });
    }
};
