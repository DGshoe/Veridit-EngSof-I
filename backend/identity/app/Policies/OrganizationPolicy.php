<?php

namespace App\Policies;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\User;

/**
 * ADR-013 — authorization combines the global profile (UserType) with the role
 * held in the organization:
 *
 * | Action                               | Who                                         |
 * |--------------------------------------|---------------------------------------------|
 * | See organization and members         | any active member; global admin (read only) |
 * | Rename, see/cancel invitations       | owner, administrator                        |
 * | Invite / remove                      | owner: anyone but themself; admin: "membro" |
 * | Change role, transfer, deactivate    | owner                                       |
 * | Leave                                | any member except the owner                 |
 * | Accept / decline an invitation       | the invited user                            |
 */
class OrganizationPolicy
{
    public function view(User $actor, Organization $organization): bool
    {
        return $actor->isAdmin() || $organization->membershipOf($actor) !== null;
    }

    public function update(User $actor, Organization $organization): bool
    {
        return $organization->isActive() && (bool) $organization->roleOf($actor)?->isManager();
    }

    public function deactivate(User $actor, Organization $organization): bool
    {
        return $organization->isActive() && $organization->roleOf($actor) === OrganizationRole::Owner;
    }

    public function viewInvitations(User $actor, Organization $organization): bool
    {
        return (bool) $organization->roleOf($actor)?->isManager();
    }

    public function invite(User $actor, Organization $organization, OrganizationRole $role): bool
    {
        return $organization->isActive() && (bool) $organization->roleOf($actor)?->canManage($role);
    }

    public function cancelInvitation(User $actor, Organization $organization, OrganizationInvitation $invitation): bool
    {
        return (bool) $organization->roleOf($actor)?->canManage($invitation->role);
    }

    /** Remove another member, or leave (target is the actor themself). */
    public function removeMember(User $actor, Organization $organization, OrganizationMembership $target): bool
    {
        if ($target->user_id === $actor->id) {
            return true; // leaving; the owner case is a business rule (422) in the service
        }

        return $organization->isActive() && (bool) $organization->roleOf($actor)?->canManage($target->role);
    }

    public function changeRole(User $actor, Organization $organization, OrganizationMembership $target): bool
    {
        return $organization->isActive()
            && $organization->roleOf($actor) === OrganizationRole::Owner
            && $target->role !== OrganizationRole::Owner;
    }

    public function transferOwnership(User $actor, Organization $organization): bool
    {
        return $organization->isActive() && $organization->roleOf($actor) === OrganizationRole::Owner;
    }

    public function respondInvitation(User $actor, OrganizationInvitation $invitation): bool
    {
        return $invitation->user_id === $actor->id;
    }
}
