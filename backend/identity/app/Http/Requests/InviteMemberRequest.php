<?php

namespace App\Http\Requests;

use App\Enums\OrganizationRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Invite an already registered user to an organization (ADR-013). */
class InviteMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // OrganizationPolicy::invite in the controller (depends on the role)
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : $this->input('email'),
            'role' => $this->input('role', OrganizationRole::Member->value),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:150'],
            'role' => ['required', 'string', Rule::in(OrganizationRole::ASSIGNABLE)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'email.required' => 'Informe o e-mail do usuário.',
            'email.email' => 'Informe um e-mail válido.',
            'role.in' => 'Cargo inválido. Use: administrador ou membro.',
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->validated('role'));
    }
}
