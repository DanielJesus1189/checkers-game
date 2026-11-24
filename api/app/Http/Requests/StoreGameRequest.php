<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreGameRequest extends FormRequest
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
            'uuid' => ['sometimes', 'uuid'],
            'player1_id' => [
                'sometimes',
                'integer',
                'exists:users,id',
            ],
            'player2_id' => [
                'nullable',
                'integer',
                'exists:users,id',
                'different:player1_id',
            ],
            'winner_id' => [
                'nullable',
                'integer',
                'exists:users,id',
            ],
            'type' => ['required', Rule::in(['C', 'R', 'B', 'T'])],
            'status' => ['required', Rule::in(['PE', 'PL', 'E', 'I'])],
            'end_reason' => [
                'nullable',
                Rule::in([
                    'captured',
                    'blocked',
                    'resigned',
                    'timeout',
                    'abandoned',
                    'draw_agreed',
                    'draw_repetition',
                    'draw_20_moves',
                    'draw_12_move_rule',
                ]),
            ],
            'player1_moves' => ['nullable', 'integer', 'min:0'],
            'player2_moves' => ['nullable', 'integer', 'min:0'],
            'began_at' => ['nullable', 'date'],
            'ended_at' => ['nullable', 'date', 'after_or_equal:began_at'],
            'total_time' => ['nullable', 'numeric', 'min:0'],
            'entry_fee' => ['nullable', 'integer', 'min:0'],
            'prize' => ['nullable', 'integer', 'min:0'],
            'player1_rank_before' => ['nullable', 'integer', 'min:0'],
            'player1_rank_after' => ['nullable', 'integer', 'min:0'],
            'player2_rank_before' => ['nullable', 'integer', 'min:0'],
            'player2_rank_after' => ['nullable', 'integer', 'min:0'],
            'moves' => ['nullable', 'array'],
            'is_public' => ['nullable', 'boolean'],
            'tournament_match_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * Get the validation messages for invalid fields.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'uuid.uuid' => 'The game identifier must be a valid UUID.',
            'type.in' => 'Game type must be C (Casual), R (Ranked), B (Bot) or T (Tournament).',
            'status.in' => 'Game status must be PE (Pending), PL (Playing), E (Ended) or I (Interrupted).',
            'player2_id.different' => 'Player 2 must be different from Player 1.',
        ];
    }
}
