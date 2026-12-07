<?php

namespace App\Http\Resources;

use App\Models\Organization;
use App\Support\Cnpj;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Organization as seen by the logged user: "my_role" is their role in it
 * (null for a global admin who is not a member).
 *
 * @mixin Organization
 */
class OrganizationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'cnpj' => Cnpj::format($this->cnpj), // company data (public), shown in full
            'status' => $this->status->value,
            'my_role' => $request->user() ? $this->roleOf($request->user())?->value : null,
            'members_count' => $this->whenCounted('activeMemberships', fn () => $this->active_memberships_count),
            'created_at' => $this->created_at?->toIso8601String(),
            'deactivated_at' => $this->deactivated_at?->toIso8601String(),
        ];
    }
}
