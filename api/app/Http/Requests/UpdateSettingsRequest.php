<?php

namespace App\Http\Requests;

use App\UserRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->role === UserRole::Admin;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'currency_name' => ['sometimes', 'required', 'string', 'min:1', 'max:50'],
            'currency_symbol' => ['sometimes', 'required', 'string', 'min:1', 'max:10'],
            'exchange_rate' => ['sometimes', 'required', 'integer', 'min:1'],
            'fee_percent' => ['sometimes', 'required', 'integer', 'min:0', 'max:99'],
            'ranked_entry_fee' => ['sometimes', 'required', 'integer', 'min:0'],
            'rank_k' => ['sometimes', 'required', 'integer', 'min:1', 'max:100'],
            'rank_initial' => ['sometimes', 'required', 'integer', 'min:1'],
            'game_clock_seconds' => ['sometimes', 'required', 'integer', 'min:30', 'max:7200'],
            'reconnect_grace_seconds' => ['sometimes', 'required', 'integer', 'min:0', 'max:600'],
        ];
    }

    /** @return array<int, callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $allowed = array_keys($this->rules());
            foreach (array_diff(array_keys($this->all()), $allowed) as $key) {
                $validator->errors()->add($key, "Definição desconhecida ou não editável: {$key}");
            }
        }];
    }
}
