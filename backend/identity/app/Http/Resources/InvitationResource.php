<?php

namespace App\Http\Resources;

use App\Models\OrganizationInvitation;
use App\Support\Mask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Invitation to an organization. The invited user's e-mail is masked (ADR-012).
 *
 * @mixin OrganizationInvitation
 */
class InvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'organization' => ['id' => $this->organization_id, 'name' => $this->organization->name],
            'role' => $this->role->value,
            'status' => $this->effectiveStatus()->value,
            'invited_user' => [
                'id' => $this->user_id,
                'name' => $this->user->name,
                'email' => Mask::email($this->user->email),
            ],
            'invited_by' => ['id' => $this->invited_by, 'name' => $this->inviter->name],
            'expires_at' => $this->expires_at->toIso8601String(),
            'responded_at' => $this->responded_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
