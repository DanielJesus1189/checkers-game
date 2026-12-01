<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminStoreTournamentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'entry_fee' => ['required', 'integer', 'min:0'],
            'max_players' => ['required', 'integer', Rule::in([4, 8, 16])],
            'prize_scheme' => ['required', 'array'],
            'starts_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
