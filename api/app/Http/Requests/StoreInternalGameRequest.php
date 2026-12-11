<?php

namespace App\Http\Requests;

use App\GameType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StoreInternalGameRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
            'type' => ['required', Rule::enum(GameType::class)],
            'player1_id' => ['nullable', 'integer', 'exists:users,id'],
            'player2_id' => ['nullable', 'integer', 'exists:users,id'],
            'bot_level' => ['nullable', 'string', 'max:32'],
            'is_public' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * The WebSocket server is the only writer; the service token middleware
     * authenticates it before this request is validated.
     */
    public function after(): array
    {
        return [function (): void {
            $type = GameType::tryFrom((string) $this->input('type'));
            $player1Id = $this->input('player1_id');
            $player2Id = $this->input('player2_id');

            if ($type === null) {
                return;
            }

            if ($type === GameType::Ranked || $type === GameType::Tournament) {
                $messages = [];

                if ($player1Id === null) {
                    $messages['player1_id'] = 'Este tipo de jogo requer o jogador 1.';
                }

                if ($player2Id === null) {
                    $messages['player2_id'] = 'Este tipo de jogo requer o jogador 2.';
                }

                if ($player1Id !== null && $player2Id !== null && (int) $player1Id === (int) $player2Id) {
                    $messages['player2_id'] = 'O mesmo jogador não pode jogar dos dois lados.';
                }

                if ($messages !== []) {
                    throw ValidationException::withMessages($messages);
                }
            }

            if ($type === GameType::Casual || $type === GameType::Bot) {
                if ($player1Id === null && $player2Id === null) {
                    throw ValidationException::withMessages([
                        'player1_id' => 'É necessário pelo menos um jogador registado para o histórico.',
                    ]);
                }

                if ($player1Id !== null && $player2Id !== null && (int) $player1Id === (int) $player2Id) {
                    throw ValidationException::withMessages([
                        'player2_id' => 'O mesmo jogador não pode jogar dos dois lados.',
                    ]);
                }
            }
        }];
    }
}
