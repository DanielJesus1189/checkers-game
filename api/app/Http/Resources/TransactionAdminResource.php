<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionAdminResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'nickname' => $this->user->nickname,
                'email' => $this->user->email,
            ]),
            'type' => $this->type?->value ?? $this->type,
            'status' => $this->status?->value ?? $this->status,
            'amount_eur' => $this->amount_eur,
            'amount_dc' => $this->amount_dc,
            'fee_dc' => $this->fee_dc,
            'balance_after' => $this->balance_after,
            'reference' => $this->reference,
            'external_reference' => $this->external_reference,
            'game_id' => $this->game_id,
            'tournament_id' => $this->tournament_id,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
