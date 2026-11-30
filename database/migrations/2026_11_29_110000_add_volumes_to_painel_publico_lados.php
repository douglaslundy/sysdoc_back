<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('painel_publico_lados', function (Blueprint $table) {
            // Volume (0-100) do vídeo na tela e com o painel de senha na frente (vídeo segue tocando por trás).
            if (! Schema::hasColumn('painel_publico_lados', 'volume_midia')) {
                $table->unsignedTinyInteger('volume_midia')->default(100)->after('cnes');
            }
            if (! Schema::hasColumn('painel_publico_lados', 'volume_fundo')) {
                $table->unsignedTinyInteger('volume_fundo')->default(15)->after('volume_midia');
            }
        });
    }

    public function down(): void
    {
        Schema::table('painel_publico_lados', function (Blueprint $table) {
            $table->dropColumn(['volume_midia', 'volume_fundo']);
        });
    }
};
