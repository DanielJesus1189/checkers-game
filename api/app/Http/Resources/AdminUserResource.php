<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'nickname' => $this->nickname,
            'email' => $this->email,
            'role' => $this->role?->value ?? $this->role,
            'blocked' => (bool) $this->blocked,
            'blocked_at' => $this->blocked_at?->toISOString(),
            'blocked_reason' => $this->blocked_reason,
            'blocked_by' => $this->blocked_by,
            'admin_note' => $this->admin_note,
            'rank' => $this->rank,
            'photo_url' => $this->photo_url,
            'email_verified_at' => $this->email_verified_at?->toISOString(),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
            'deleted_at' => $this->deleted_at?->toISOString(),
        ];
    }
}
