<?php

namespace App\Http\Requests;

use App\Models\Organization;
use App\Rules\Cnpj;
use App\Support\Cnpj as CnpjHelper;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create (POST: name and CNPJ required) or update (PATCH: name and/or CNPJ)
 * an organization (ADR-013). The CNPJ is unique among all organizations,
 * deactivated ones included.
 */
class OrganizationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // creation: any active user; update: OrganizationPolicy in the controller
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }

        if (is_string($this->input('cnpj'))) {
            $this->merge(['cnpj' => CnpjHelper::normalize($this->input('cnpj'))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organization = $this->route('organization');
        $creating = ! $organization instanceof Organization;

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'required', 'string', 'min:3', 'max:150'],
            'cnpj' => [
                $creating ? 'required' : 'sometimes', 'required', 'string', new Cnpj,
                Rule::unique('organizations', 'cnpj')->ignore($creating ? null : $organization->id),
            ],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe o nome da organização.',
            'name.min' => 'O nome da organização deve ter pelo menos 3 caracteres.',
            'name.max' => 'O nome da organização deve ter no máximo 150 caracteres.',
            'cnpj.required' => 'Informe o CNPJ da organização.',
            'cnpj.unique' => 'Já existe uma organização com este CNPJ.',
        ];
    }

    /** Validated attributes, ready to be stored. @return array{name?: string, cnpj?: string} */
    public function organizationData(): array
    {
        return $this->safe()->only(['name', 'cnpj']);
    }
}
