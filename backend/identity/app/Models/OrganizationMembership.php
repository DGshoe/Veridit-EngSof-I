<?php

namespace App\Models;

use App\Enums\MembershipEndReason;
use App\Enums\OrganizationRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Link between an existing user and an organization, with a role (ADR-013).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $user_id
 * @property OrganizationRole $role
 * @property Carbon $created_at
 * @property ?Carbon $ended_at
 * @property ?MembershipEndReason $end_reason
 * @property-read Organization $organization
 * @property-read User $user
 */
class OrganizationMembership extends Model
{
    use HasUuids;

    protected $fillable = ['organization_id', 'user_id', 'role', 'ended_at', 'end_reason'];

    protected function casts(): array
    {
        return [
            'role' => OrganizationRole::class,
            'ended_at' => 'datetime',
            'end_reason' => MembershipEndReason::class,
        ];
    }

    /** @param Builder<self> $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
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
}
