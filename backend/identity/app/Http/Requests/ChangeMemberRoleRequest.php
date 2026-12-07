<?php

namespace App\Http\Requests;

use App\Enums\OrganizationRole;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Owner changes a member's role (the owner role itself moves only by transfer). */
class ChangeMemberRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // OrganizationPolicy::changeRole in the controller
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(OrganizationRole::ASSIGNABLE)],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'role.required' => 'Informe o cargo.',
            'role.in' => 'Cargo inválido. Use: administrador ou membro (para proprietário, transfira a propriedade).',
        ];
    }

    public function role(): OrganizationRole
    {
        return OrganizationRole::from($this->validated('role'));
    }
}
