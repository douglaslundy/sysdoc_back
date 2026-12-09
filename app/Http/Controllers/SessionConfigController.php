<?php

namespace App\Http\Controllers;

use App\Models\SessionConfig;
use App\Services\AuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SessionConfigController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'idle_timeout_minutes' => ['required', 'integer', 'between:'.SessionConfig::MIN_MINUTES.','.SessionConfig::MAX_MINUTES],
        ]);

        $old = SessionConfig::idleMinutes();
        $config = SessionConfig::query()->first() ?? new SessionConfig();
        $config->fill($data + ['updated_by' => $request->user()->id])->save();

        AuditService::record('UPDATE', $config, ['idle_timeout_minutes' => $old], ['idle_timeout_minutes' => $data['idle_timeout_minutes']]);

        return response()->json($this->payload());
    }

    private function payload(): array
    {
        return [
            'idle_timeout_minutes' => SessionConfig::idleMinutes(),
            'min' => SessionConfig::MIN_MINUTES,
            'max' => SessionConfig::MAX_MINUTES,
        ];
    }
}
