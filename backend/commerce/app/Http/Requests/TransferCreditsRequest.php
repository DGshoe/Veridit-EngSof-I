<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** ADR-014 — transfer credits to another member of the same organization. */
class TransferCreditsRequest extends FormRequest
{
    public const MAX_AMOUNT = 10000;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'uuid'],
            'recipient_user_id' => ['required', 'uuid'],
            'amount' => ['required', 'integer', 'min:1', 'max:'.self::MAX_AMOUNT],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            $key = $this->header('Idempotency-Key');
            if ($key !== null && ! preg_match('/^[A-Za-z0-9_\-:.]{8,100}$/', $key)) {
                $validator->errors()->add('idempotency_key', 'O cabeçalho Idempotency-Key deve ter de 8 a 100 caracteres (letras, números, - _ : .).');
            }
        }];
    }

    public function messages(): array
    {
        return [
            'amount.min' => 'Transfira pelo menos 1 crédito.',
            'amount.max' => 'Transfira no máximo '.self::MAX_AMOUNT.' créditos por vez.',
        ];
    }

    public function idempotencyKey(): ?string
    {
        return $this->header('Idempotency-Key') ?: null;
    }
}
