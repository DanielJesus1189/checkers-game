<?php

namespace App\Services;

use App\Models\AdminLog;
use App\Models\User;
use Illuminate\Http\Request;

class AdminLogger
{
    /**
     * @param  array<string, mixed>|null  $details
     */
    public function log(User $admin, string $action, string $targetType, int $targetId, ?array $details = null, ?Request $request = null): AdminLog
    {
        return AdminLog::query()->create([
            'admin_id' => $admin->id,
            'action' => $action,
            'target_type' => $targetType,
            'target_id' => $targetId,
            'details' => $details,
            'ip' => $request?->ip(),
            'created_at' => now(),
        ]);
    }
}
