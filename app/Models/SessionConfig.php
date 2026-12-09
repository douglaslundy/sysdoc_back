<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class SessionConfig extends Model
{
    public const DEFAULT_MINUTES = 30;
    public const MIN_MINUTES = 5;
    public const MAX_MINUTES = 480;

    protected $fillable = ['idle_timeout_minutes', 'updated_by'];

    protected $casts = ['idle_timeout_minutes' => 'integer'];

    /** Minutos de inatividade permitidos. Sem a tabela (antes da migration) vale o padrao. */
    public static function idleMinutes(): int
    {
        if (! Schema::hasTable('session_configs')) {
            return self::DEFAULT_MINUTES;
        }

        $value = (int) (static::query()->value('idle_timeout_minutes') ?: self::DEFAULT_MINUTES);

        return max(self::MIN_MINUTES, min(self::MAX_MINUTES, $value));
    }
}
