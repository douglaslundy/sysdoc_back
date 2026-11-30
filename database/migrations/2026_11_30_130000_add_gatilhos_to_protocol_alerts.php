<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('protocol_alerts', 'gatilhos')) {
            Schema::table('protocol_alerts', function (Blueprint $table) {
                // Alertas de cidadão e e-SUS: várias ações num só alerta. `gatilho` guarda a primeira.
                $table->json('gatilhos')->nullable()->after('gatilho');
            });
        }

        DB::table('protocol_alerts')->whereIn('modulo', ['cidadao', 'esus'])->whereNull('gatilhos')
            ->orderBy('id')->get(['id', 'gatilho'])
            ->each(fn ($a) => DB::table('protocol_alerts')->where('id', $a->id)->update(['gatilhos' => json_encode([$a->gatilho])]));
    }

    public function down(): void
    {
        if (Schema::hasColumn('protocol_alerts', 'gatilhos')) {
            Schema::table('protocol_alerts', fn (Blueprint $table) => $table->dropColumn('gatilhos'));
        }
    }
};
