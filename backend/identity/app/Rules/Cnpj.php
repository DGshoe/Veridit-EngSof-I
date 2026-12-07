<?php

namespace App\Rules;

use App\Support\Cnpj as CnpjHelper;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valid Brazilian CNPJ (masked or not, numeric or alphanumeric): check digits,
 * no repeated sequences.
 */
class Cnpj implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! CnpjHelper::isValid($value)) {
            $fail('CNPJ inválido.');
        }
    }
}
