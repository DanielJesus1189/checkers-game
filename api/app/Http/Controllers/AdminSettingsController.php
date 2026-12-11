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
                ['key' => 'currency_name', 'label' => 'Nome da moeda', 'type' => 'string', 'value' => $this->settings->string('currency_name'), 'editable' => true, 'description' => 'Nome apresentado da moeda virtual'],
                ['key' => 'currency_symbol', 'label' => 'Símbolo da moeda', 'type' => 'string', 'value' => $this->settings->string('currency_symbol'), 'editable' => true, 'description' => 'Símbolo curto (ex.: Coins)'],
            ],
            'economy' => [
                ['key' => 'exchange_rate', 'label' => 'Taxa de câmbio (EUR para Coins)', 'type' => 'integer', 'value' => $this->settings->integer('exchange_rate'), 'editable' => true, 'description' => '1 EUR = N Coins', 'min' => 1],
                ['key' => 'fee_percent', 'label' => 'Comissão da plataforma (%)', 'type' => 'integer', 'value' => $this->settings->integer('fee_percent'), 'editable' => false, 'description' => 'Fixo pelo enunciado (não editável)'],
                ['key' => 'ranked_entry_fee', 'label' => 'Taxa de entrada ranked (Coins)', 'type' => 'integer', 'value' => $this->settings->rankedEntryFee(), 'editable' => true, 'description' => 'Taxa de entrada para jogos ranked', 'min' => 0],
            ],
            'rank' => [
                ['key' => 'rank_initial', 'label' => 'Rank inicial', 'type' => 'integer', 'value' => $this->settings->rankInitial(), 'editable' => true, 'description' => 'Rank inicial para novos utilizadores'],
                ['key' => 'rank_k', 'label' => 'Fator K do rank', 'type' => 'integer', 'value' => $this->settings->rankK(), 'editable' => true, 'description' => 'Fator K para atualização do rank', 'min' => 1, 'max' => 100],
            ],
            'time' => [
                ['key' => 'game_clock_seconds', 'label' => 'Relógio do jogo (segundos)', 'type' => 'integer', 'value' => (int) $this->getSettingRaw('game_clock_seconds', (string) config('checkers.game.clock_seconds', 600)), 'editable' => true, 'description' => 'Tempo por jogo', 'min' => 30, 'max' => 7200],
                ['key' => 'reconnect_grace_seconds', 'label' => 'Tolerância de reconexão (segundos)', 'type' => 'integer', 'value' => (int) $this->getSettingRaw('reconnect_grace_seconds', (string) config('checkers.game.reconnect_grace_seconds', 60)), 'editable' => true, 'description' => 'Período de tolerância para reconexão', 'min' => 0, 'max' => 600],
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
            throw ValidationException::withMessages(['fee_percent' => ['A comissão (fee_percent) não é editável.']]);
        }
        foreach (array_keys($input) as $key) {
            if (! array_key_exists($key, $allowed)) {
                throw ValidationException::withMessages([$key => ["Definição desconhecida ou não editável: {$key}"]]);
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

        return response()->json(['data' => 'Definições atualizadas.']);
    }
}
