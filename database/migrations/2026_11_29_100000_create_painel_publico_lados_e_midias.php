<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('painel_publico_lados')) {
            Schema::create('painel_publico_lados', function (Blueprint $table) {
                $table->id();
                $table->string('lado', 10)->unique();
                $table->boolean('ativo')->default(false);
                $table->unsignedSmallInteger('tempo_ocioso_s')->default(30);
                $table->string('cnes', 20)->nullable();
                $table->timestamps();
            });
        }

        foreach (['esquerda', 'direita'] as $lado) {
            if (! DB::table('painel_publico_lados')->where('lado', $lado)->exists()) {
                DB::table('painel_publico_lados')->insert(['lado' => $lado, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        if (! Schema::hasTable('painel_publico_midias')) {
            Schema::create('painel_publico_midias', function (Blueprint $table) {
                $table->id();
                $table->string('lado', 10)->index();
                $table->unsignedInteger('ordem')->default(0);
                $table->string('tipo', 10);
                $table->string('url', 500)->nullable();
                $table->string('arquivo', 500)->nullable();
                $table->unsignedSmallInteger('duracao_s')->default(10);
                $table->boolean('ativo')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('painel_publico_midias');
        Schema::dropIfExists('painel_publico_lados');
    }
};
