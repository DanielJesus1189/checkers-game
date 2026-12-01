<?php

namespace App\Http\Controllers;

use App\AdminAction;
use App\Models\Setting;
use App\Services\AdminLogger;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AdminSettingsController extends Controller
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly AdminLogger $adminLogger,
    ) {}

    public function index(): JsonResponse
    {
        $data = [
            'currency' => [
                ['key' => 'currency_name', 'label' => 'Currency name', 'type' => 'string', 'value' => $this->settings->string('currency_name'), 'editable' => true, 'description' => 'Display name of in-game currency'],
                ['key' => 'currency_symbol', 'label' => 'Currency symbol', 'type' => 'string', 'value' => $this->settings->string('currency_symbol'), 'editable' => true, 'description' => 'Short symbol (e.g. DC)'],
            ],
            'economy' => [
                ['key' => 'exchange_rate', 'label' => 'Exchange rate (EUR to DC)', 'type' => 'integer', 'value' => $this->settings->integer('exchange_rate'), 'editable' => true, 'description' => '1 EUR = N DC', 'min' => 1],
                ['key' => 'fee_percent', 'label' => 'Platform fee (%)', 'type' => 'integer', 'value' => $this->settings->integer('fee_percent'), 'editable' => false, 'description' => 'Fixed by assignment (not editable)'],
                ['key' => 'ranked_entry_fee', 'label' => 'Ranked entry fee (DC)', 'type' => 'integer', 'value' => $this->settings->rankedEntryFee(), 'editable' => true, 'description' => 'Entry fee for ranked games', 'min' => 0],
            ],
            'rank' => [
                ['key' => 'rank_initial', 'label' => 'Initial rank', 'type' => 'integer', 'value' => $this->settings->rankInitial(), 'editable' => true, 'description' => 'Starting rank for new users'],
                ['key' => 'rank_k', 'label' => 'Rank K factor', 'type' => 'integer', 'value' => $this->settings->rankK(), 'editable' => true, 'description' => 'K factor for rank updates', 'min' => 1, 'max' => 100],
            ],
            'time' => [
                ['key' => 'game_clock_seconds', 'label' => 'Game clock (seconds)', 'type' => 'integer', 'value' => (int) $this->getSettingRaw('game_clock_seconds', (string) config('checkers.game.clock_seconds', 600)), 'editable' => true, 'description' => 'Clock per game', 'min' => 30, 'max' => 7200],
                ['key' => 'reconnect_grace_seconds', 'label' => 'Reconnect grace (seconds)', 'type' => 'integer', 'value' => (int) $this->getSettingRaw('reconnect_grace_seconds', (string) config('checkers.game.reconnect_grace_seconds', 60)), 'editable' => true, 'description' => 'Grace period to reconnect', 'min' => 0, 'max' => 600],
            ],
        ];

        return response()->json(['data' => $data]);
    }

    private function getSettingRaw(string $key, string $default): string
    {
        $row = Setting::query()->where('key', $key)->first();

        return $row?->value ?? $default;
    }

    public function update(Request $request): JsonResponse
    {
        $allowed = [
            'currency_name' => ['string', 'required', 'min:1', 'max:50'],
            'currency_symbol' => ['string', 'required', 'min:1', 'max:10'],
            'exchange_rate' => ['integer', 'required', 'min:1'],
            'ranked_entry_fee' => ['integer', 'required', 'min:0'],
            'rank_k' => ['integer', 'required', 'min:1', 'max:100'],
            'rank_initial' => ['integer', 'required', 'min:1'],
            'game_clock_seconds' => ['integer', 'required', 'min:30', 'max:7200'],
            'reconnect_grace_seconds' => ['integer', 'required', 'min:0', 'max:600'],
        ];

        $input = $request->all();
        if (array_key_exists('fee_percent', $input)) {
            throw ValidationException::withMessages(['fee_percent' => ['fee_percent is not editable.']]);
        }
        foreach (array_keys($input) as $key) {
            if (! array_key_exists($key, $allowed)) {
                throw ValidationException::withMessages([$key => ["Unknown or non-editable setting: {$key}"]]);
            }
        }

        $rules = [];
        foreach ($input as $key => $val) {
            $rules[$key] = $allowed[$key];
        }
        $validator = Validator::make($input, $rules);
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
        $validated = $validator->validated();

        foreach ($validated as $key => $value) {
            $oldValue = match ($key) {
                'currency_name' => $this->settings->string('currency_name'),
                'currency_symbol' => $this->settings->string('currency_symbol'),
                'exchange_rate' => (string) $this->settings->integer('exchange_rate'),
                'ranked_entry_fee' => (string) $this->settings->rankedEntryFee(),
                'rank_k' => (string) $this->settings->rankK(),
                'rank_initial' => (string) $this->settings->rankInitial(),
                'game_clock_seconds' => $this->getSettingRaw('game_clock_seconds', (string) config('checkers.game.clock_seconds', 600)),
                'reconnect_grace_seconds' => $this->getSettingRaw('reconnect_grace_seconds', (string) config('checkers.game.reconnect_grace_seconds', 60)),
                default => null,
            };
            $newValue = is_int($value) ? (string) $value : (string) $value;
            $this->settings->put($key, $newValue, is_int($value) ? 'integer' : 'string');
            $this->adminLogger->log($request->user(), AdminAction::SettingsUpdated->value, 'setting', 0, [
                'key' => $key,
                'old' => $oldValue,
                'new' => $newValue,
            ], $request);
        }

        return response()->json(['data' => 'Settings updated']);
    }
}
