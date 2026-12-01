<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminUpdateTournamentRequest extends FormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'entry_fee' => ['sometimes', 'required', 'integer', 'min:0'],
            'max_players' => ['sometimes', 'required', 'integer', Rule::in([4, 8, 16])],
            'prize_scheme' => ['sometimes', 'required', 'array'],
            'starts_at' => ['nullable', 'date', 'after:now'],
        ];
    }
}
