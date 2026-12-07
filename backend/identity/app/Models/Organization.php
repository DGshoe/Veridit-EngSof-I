<?php

namespace App\Models;

use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ADR-013 — organization profile. Has no credentials of its own: access is
 * always through the members' user accounts.
 *
 * @property string $id
 * @property string $name
 * @property ?string $cnpj 14 characters, normalized; null only for organizations created before the column existed
 * @property OrganizationStatus $status
 * @property string $created_by
 * @property ?Carbon $deactivated_at
 * @property Carbon $created_at
 */
class Organization extends Model
{
    use HasUuids;

    protected $fillable = ['name', 'cnpj', 'status', 'created_by', 'deactivated_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'ativa'];

    protected function casts(): array
    {
        return [
            'status' => OrganizationStatus::class,
            'deactivated_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === OrganizationStatus::Active;
    }

    /** @return HasMany<OrganizationMembership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(OrganizationMembership::class);
    }

    /** @return HasMany<OrganizationMembership, $this> */
    public function activeMemberships(): HasMany
    {
        return $this->memberships()->whereNull('ended_at');
    }

    /** @return HasMany<OrganizationInvitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(OrganizationInvitation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Active membership of a user, or null. */
    public function membershipOf(User|string $user): ?OrganizationMembership
    {
        $userId = $user instanceof User ? $user->id : $user;

        return $this->activeMemberships()->where('user_id', $userId)->first();
    }

    public function roleOf(User|string $user): ?OrganizationRole
    {
        return $this->membershipOf($user)?->role;
    }
}
