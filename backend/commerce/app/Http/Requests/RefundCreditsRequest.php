<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Contract with Evidence: give back the credits of a capture that failed (idempotent by capture_id). */
class RefundCreditsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // guarded by the service token middleware
    }

    public function rules(): array
    {
        return [
            'user_id' => ['required', 'uuid'],
            'capture_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-:.]+$/'],
        ];
    }
}
