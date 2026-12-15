<?php

namespace App\Http\Resources;

use App\UserRole;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'nickname' => $this->nickname,
            'email' => $this->email,
            'role' => $this->role->value,
            'rank' => $this->rank,
            'balance' => $this->when(
                $viewer?->id === $this->id,
                fn () => (int) ($this->wallet?->balance ?? 0),
            ),
            'photo_url' => $this->photo_url,
            'created_at' => $this->created_at,
            'blocked' => $this->when(
                $viewer?->role === UserRole::Admin,
                $this->blocked,
            ),
            'deleted_at' => $this->when(
                $viewer?->role === UserRole::Admin,
                $this->deleted_at,
            ),
        ];
    }
}
