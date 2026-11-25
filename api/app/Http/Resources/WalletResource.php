<?php

namespace App\Http\Resources;

use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class WalletResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly SettingsService $settings)
    {
        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'balance' => $this->balance,
            'currency' => [
                'name' => $this->settings->string('currency_name'),
                'symbol' => $this->settings->string('currency_symbol'),
            ],
            'exchange_rate' => $this->settings->exchangeRate(),
            'fee_percent' => $this->settings->feePercent(),
        ];
    }
}
