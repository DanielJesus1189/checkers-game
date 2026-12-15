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
            'amount' => $this->amount,
            'euro_value' => $this->euro_value,
            'fee' => $this->fee,
            'balance_after' => $this->balance_after,
            'payment_type' => $this->payment_type?->value,
            'payment_reference' => $this->payment_reference,
            'game_id' => $this->game_id,
            'tournament_id' => $this->tournament_id,
            'failure_reason' => $this->failure_reason,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
