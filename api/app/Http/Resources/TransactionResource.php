<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TransactionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'status' => $this->status->value,
            'amount' => $this->amount,
            'balance_after' => $this->balance_after,
            'fee' => $this->fee,
            'euro_value' => $this->euro_value,
            'payment_type' => $this->payment_type?->value,
            'payment_reference' => $this->payment_reference,
            'game_id' => $this->game_id,
            'tournament_id' => $this->tournament_id,
            'failure_reason' => $this->failure_reason,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
