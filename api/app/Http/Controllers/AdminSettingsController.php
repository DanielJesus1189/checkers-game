<?php

namespace App\Http\Controllers;

use App\AdminAction;
use App\Http\Requests\UpdateSettingsRequest;
use App\Models\Setting;
use App\Services\AdminLogger;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;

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
                ['key' => 'currency_symbol', 'label' => 'Símbolo da moeda', 'type' => 'string', 'value' => $this->settings->string('currency_symbol'), 'editable' => true, 'description' => 'Símbolo curto apresentado nos montantes'],
            ],
            'economy' => [
                ['key' => 'exchange_rate', 'label' => 'Taxa de câmbio (EUR para '.$this->settings->string('currency_name').')', 'type' => 'integer', 'value' => $this->settings->integer('exchange_rate'), 'editable' => true, 'description' => 'Montante recebido por euro', 'min' => 1],
                ['key' => 'fee_percent', 'label' => 'Comissão da plataforma (%)', 'type' => 'integer', 'value' => $this->settings->feePercent(), 'editable' => true, 'description' => 'Comissão aplicada a depósitos e levantamentos', 'min' => 0, 'max' => 99],
                ['key' => 'ranked_entry_fee', 'label' => 'Taxa de entrada ranked ('.$this->settings->string('currency_symbol').')', 'type' => 'integer', 'value' => $this->settings->rankedEntryFee(), 'editable' => true, 'description' => 'Taxa de entrada para jogos ranked', 'min' => 0],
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

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        $validated = $request->validated();

        foreach ($validated as $key => $value) {
            $oldValue = match ($key) {
                'currency_name' => $this->settings->string('currency_name'),
                'currency_symbol' => $this->settings->string('currency_symbol'),
                'exchange_rate' => (string) $this->settings->integer('exchange_rate'),
                'fee_percent' => (string) $this->settings->feePercent(),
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
