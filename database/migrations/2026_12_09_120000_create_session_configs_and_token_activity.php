<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_configs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('idle_timeout_minutes')->default(30);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });

        // Ultima atividade REAL do usuario (heartbeat do front), separada do last_used_at do Sanctum,
        // que tambem sobe com polling automatico (chat, presenca).
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->timestamp('last_activity_at')->nullable();
        });

        $categoria = DB::table('page_categories')->where('nome', 'Sistema')->first();

        DB::table('system_pages')->updateOrInsert(
            ['path' => '/sistema/sessao'],
            [
                'titulo' => 'Sessão',
                'icone' => 'clock',
                'categoria' => 'Sistema',
                'category_id' => $categoria?->id,
                'ordem' => 7,
                'ativo' => true,
                'updated_at' => now(),
            ]
        );

        $profile = DB::table('access_profiles')->where('slug', 'admin')->first();
        $page = DB::table('system_pages')->where('path', '/sistema/sessao')->first();

        if ($profile && $page) {
            DB::table('profile_page_permissions')->updateOrInsert(
                ['access_profile_id' => $profile->id, 'system_page_id' => $page->id],
                ['updated_at' => now()]
            );
        }
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn('last_activity_at');
        });
        Schema::dropIfExists('session_configs');
    }
};
