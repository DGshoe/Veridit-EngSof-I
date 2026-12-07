<?php

namespace App\Http\Resources;

use App\Models\OrganizationMembership;
use App\Support\Mask;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Member of an organization. Other members' e-mails are masked (ADR-012);
 * CPF and OAB are never shown here.
 *
 * @mixin OrganizationMembership
 */
class MemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isMe = $request->user()?->id === $this->user_id;

        return [
            'user' => [
                'id' => $this->user_id,
                'name' => $this->user->name,
                'email' => $isMe ? $this->user->email : Mask::email($this->user->email),
            ],
            'role' => $this->role->value,
            'joined_at' => $this->created_at->toIso8601String(),
        ];
    }
}
