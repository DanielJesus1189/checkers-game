<?php

namespace App\Http\Requests;

use App\GameEndReason;
use App\Models\Game;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FinishGameRequest extends FormRequest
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
            'winner_id' => ['nullable', 'integer', 'exists:users,id'],
            'end_reason' => ['required', Rule::enum(GameEndReason::class)],
            'moves' => ['required', 'array'],
            'player1_moves' => ['required', 'integer', 'min:0'],
            'player2_moves' => ['required', 'integer', 'min:0'],
            'ended_at' => ['required', 'date'],
        ];
    }

    /**
     * Validate the winner against the game stored for this UUID.
     */
    public function after(): array
    {
        return [function (): void {
            $game = Game::query()->where('uuid', $this->route('uuid'))->first();

            if ($game === null) {
                return;
            }

            $winnerId = $this->input('winner_id');

            if ($winnerId === null) {
                return;
            }

            $participants = array_filter([$game->player1_id, $game->player2_id]);

            if (! in_array((int) $winnerId, $participants, true)) {
                throw ValidationException::withMessages([
                    'winner_id' => 'O vencedor tem de ser um dos dois jogadores.',
                ]);
            }
        }];
    }
}
