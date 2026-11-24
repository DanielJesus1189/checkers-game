<?php

namespace App\Http\Resources;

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
            'email' => $this->when(
                $viewer !== null && ($viewer->id === $this->id || $viewer->role === 'admin'),
                $this->email,
            ),
            'role' => $this->role,
            'blocked' => $this->blocked,
            'rank' => $this->rank,
            'created_at' => $this->created_at,
        ];
    }
}
