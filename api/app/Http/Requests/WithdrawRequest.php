<?php

namespace App\Http\Requests;

use App\PaymentType;
use App\Rules\PaymentReference;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WithdrawRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(PaymentType::class)],
            'reference' => [
                'required',
                'string',
                'max:255',
                new PaymentReference($this->paymentType()),
            ],
            'value' => ['required', 'integer', 'min:1', 'max:99'],
            'idempotency_key' => ['sometimes', 'nullable', 'string', 'min:1', 'max:255'],
        ];
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $key = $this->header('Idempotency-Key') ?? $this->input('idempotency_key');
        $type = $this->input('type');
        $reference = $this->input('reference');

        if (is_string($key)) {
            $key = trim($key);
            $this->merge(['idempotency_key' => $key === '' ? null : $key]);
        }
        if ($type === PaymentType::Iban->value && is_string($reference)) {
            $this->merge(['reference' => mb_strtoupper($reference)]);
        }
    }

    private function paymentType(): ?PaymentType
    {
        $type = $this->input('type');

        return is_string($type) ? PaymentType::tryFrom($type) : null;
    }
}
