<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Create or rename an organization (ADR-013). */
class OrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // creation: any active user; rename: OrganizationPolicy in the controller
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da organização.',
            'name.min' => 'O nome da organização deve ter pelo menos 3 caracteres.',
            'name.max' => 'O nome da organização deve ter no máximo 150 caracteres.',
        ];
    }
}
