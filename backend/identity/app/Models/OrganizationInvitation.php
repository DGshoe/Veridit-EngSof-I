<?php

namespace App\Models;

use App\Enums\InvitationStatus;
use App\Enums\OrganizationRole;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Invitation of an already registered user to an organization (ADR-013).
 * The membership exists only after the user accepts.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property OrganizationRole $role
 * @property string $invited_by
 * @property InvitationStatus $status
 * @property Carbon $expires_at
 * @property ?Carbon $responded_at
 * @property Carbon $created_at
 * @property-read Organization $organization
 * @property-read User $user
 * @property-read User $inviter
 */
class OrganizationInvitation extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'user_id', 'role', 'invited_by', 'status', 'expires_at', 'responded_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pendente'];

    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'status' => InvitationStatus::class,
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    /** Status as seen by clients: a pending invitation past its deadline is "expirado". */
    public function effectiveStatus(): InvitationStatus
    {
        return $this->status === InvitationStatus::Pending && $this->expires_at->isPast()
            ? InvitationStatus::Expired
            : $this->status;
    }

    public function isOpen(): bool
    {
        return $this->effectiveStatus() === InvitationStatus::Pending;
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
