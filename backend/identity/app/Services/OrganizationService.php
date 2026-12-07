<?php

namespace App\Services;

use App\Enums\InvitationStatus;
use App\Enums\MembershipEndReason;
use App\Enums\OrganizationRole;
use App\Enums\OrganizationStatus;
use App\Enums\UserStatus;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMembership;
use App\Models\OutboxMessage;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ADR-013 — organization profile, memberships and roles.
 *
 * Authorization (who may do what) is checked by OrganizationPolicy before these
 * methods are called; here live the state rules. Every membership change
 * records an outbox event in the same transaction (ADR-011), which Notification
 * turns into an e-mail and consumers may use to drop cached authorizations.
 */
class OrganizationService
{
    public const EVENT_INVITATION_CREATED = 'identity.organization.invitation_created';

    public const EVENT_MEMBER_ADDED = 'identity.organization.member_added';

    public const EVENT_MEMBER_ROLE_CHANGED = 'identity.organization.member_role_changed';

    public const EVENT_MEMBER_REMOVED = 'identity.organization.member_removed';

    /** The creator becomes the owner. */
    /** @param string $cnpj normalized (Cnpj::normalize) and already validated */
    public function create(User $creator, string $name, string $cnpj): Organization
    {
        return DB::transaction(function () use ($creator, $name, $cnpj) {
            $organization = Organization::query()->create(['name' => $name, 'cnpj' => $cnpj, 'created_by' => $creator->id]);

            $organization->memberships()->create(['user_id' => $creator->id, 'role' => OrganizationRole::Owner]);

            return $organization;
        });
    }

    /** @param array{name?: string, cnpj?: string} $attributes validated by OrganizationRequest */
    public function update(Organization $organization, array $attributes): Organization
    {
        $organization->update(array_intersect_key($attributes, array_flip(['name', 'cnpj'])));

        return $organization;
    }

    /**
     * Organizations are never deleted (audit, ADR-001/012): the organization is
     * deactivated, every membership ends and pending invitations are canceled.
     * Commerce then refuses credit transfers in its name (ADR-014); each former
     * member keeps their personal balance.
     */
    public function deactivate(Organization $organization): void
    {
        DB::transaction(function () use ($organization) {
            $organization = Organization::query()->lockForUpdate()->findOrFail($organization->id);

            if (! $organization->isActive()) {
                return;
            }

            $organization->update(['status' => OrganizationStatus::Deactivated, 'deactivated_at' => now()]);

            $organization->invitations()->where('status', InvitationStatus::Pending)
                ->update(['status' => InvitationStatus::Canceled->value, 'responded_at' => now()]);

            foreach ($organization->activeMemberships()->with('user')->get() as $membership) {
                $this->endMembership($organization, $membership, MembershipEndReason::OrganizationDeactivated);
            }
        });
    }

    /**
     * Invites an already registered, active user (ADR-013). The membership
     * only exists after the user accepts.
     *
     * @throws ValidationException
     */
    public function invite(Organization $organization, User $inviter, string $email, OrganizationRole $role): OrganizationInvitation
    {
        $invitee = User::query()->where('email', mb_strtolower(trim($email)))->first();

        if ($invitee === null || $invitee->status !== UserStatus::Ativo) {
            throw ValidationException::withMessages(['email' => 'Nenhum usuário ativo cadastrado com este e-mail.']);
        }

        if ($organization->membershipOf($invitee) !== null) {
            throw ValidationException::withMessages(['email' => 'Este usuário já faz parte da organização.']);
        }

        try {
            return DB::transaction(function () use ($organization, $inviter, $invitee, $role) {
                // An expired invitation no longer blocks a new one.
                $organization->invitations()
                    ->where('user_id', $invitee->id)
                    ->where('status', InvitationStatus::Pending)
                    ->where('expires_at', '<=', now())
                    ->update(['status' => InvitationStatus::Canceled->value, 'responded_at' => now()]);

                $invitation = $organization->invitations()->create([
                    'user_id' => $invitee->id,
                    'role' => $role,
                    'invited_by' => $inviter->id,
                    'expires_at' => now()->addDays(max(1, (int) config('identity.organizations.invitation_ttl_days', 7))),
                ]);

                OutboxMessage::record(self::EVENT_INVITATION_CREATED, $this->eventData($organization, $invitee, $role) + [
                    'invitation_id' => $invitation->id,
                    'invited_by_name' => $inviter->name,
                    'expires_at' => $invitation->expires_at->toIso8601String(),
                ]);

                return $invitation;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => 'Já existe um convite pendente para este usuário.']);
        }
    }

    public function cancelInvitation(OrganizationInvitation $invitation): void
    {
        if ($invitation->status !== InvitationStatus::Pending) {
            throw ValidationException::withMessages(['invitation' => 'Este convite não está mais pendente.']);
        }

        $invitation->update(['status' => InvitationStatus::Canceled, 'responded_at' => now()]);
    }

    /** @throws ValidationException */
    public function accept(OrganizationInvitation $invitation): OrganizationMembership
    {
        return DB::transaction(function () use ($invitation) {
            $invitation = OrganizationInvitation::query()->with(['organization', 'user'])->lockForUpdate()->findOrFail($invitation->id);
            $this->assertOpen($invitation);

            $organization = $invitation->organization;

            if ($organization->membershipOf($invitation->user_id) !== null) {
                $invitation->update(['status' => InvitationStatus::Accepted, 'responded_at' => now()]);

                throw ValidationException::withMessages(['invitation' => 'Você já faz parte desta organização.']);
            }

            $membership = $organization->memberships()->create(['user_id' => $invitation->user_id, 'role' => $invitation->role]);
            $invitation->update(['status' => InvitationStatus::Accepted, 'responded_at' => now()]);

            OutboxMessage::record(self::EVENT_MEMBER_ADDED, $this->eventData($organization, $invitation->user, $invitation->role));

            return $membership->setRelation('organization', $organization)->setRelation('user', $invitation->user);
        });
    }

    /** @throws ValidationException */
    public function decline(OrganizationInvitation $invitation): void
    {
        DB::transaction(function () use ($invitation) {
            $invitation = OrganizationInvitation::query()->with('organization')->lockForUpdate()->findOrFail($invitation->id);
            $this->assertOpen($invitation);

            $invitation->update(['status' => InvitationStatus::Declined, 'responded_at' => now()]);
        });
    }

    /**
     * Owner only (policy). The owner role itself moves only by transfer.
     *
     * @throws ValidationException
     */
    public function changeRole(Organization $organization, OrganizationMembership $membership, OrganizationRole $role): OrganizationMembership
    {
        if ($membership->role === $role) {
            return $membership;
        }

        return DB::transaction(function () use ($organization, $membership, $role) {
            $previous = $membership->role;
            $membership->update(['role' => $role]);

            OutboxMessage::record(self::EVENT_MEMBER_ROLE_CHANGED, $this->eventData($organization, $membership->user, $role) + [
                'previous_role' => $previous->value,
            ]);

            return $membership;
        });
    }

    /**
     * Removes a member, or lets a member leave (target = actor). The owner
     * cannot leave: they must transfer ownership first.
     *
     * @throws ValidationException
     */
    public function removeMember(Organization $organization, OrganizationMembership $membership, User $actor): void
    {
        $leaving = $membership->user_id === $actor->id;

        if ($leaving && $membership->role === OrganizationRole::Owner) {
            throw ValidationException::withMessages(['user' => 'O proprietário não pode sair: transfira a propriedade para outro membro antes.']);
        }

        DB::transaction(fn () => $this->endMembership(
            $organization,
            $membership,
            $leaving ? MembershipEndReason::Left : MembershipEndReason::Removed,
        ));
    }

    /**
     * The target member becomes the owner; the previous owner becomes an
     * administrator (one owner per organization, enforced by a unique index).
     *
     * @throws ValidationException
     */
    public function transferOwnership(Organization $organization, OrganizationMembership $owner, OrganizationMembership $target): void
    {
        if ($owner->is($target)) {
            throw ValidationException::withMessages(['user_id' => 'Você já é o proprietário desta organização.']);
        }

        DB::transaction(function () use ($organization, $owner, $target) {
            $previousTarget = $target->role;

            // Demote first: the partial unique index allows only one active owner.
            $owner->update(['role' => OrganizationRole::Admin]);
            $target->update(['role' => OrganizationRole::Owner]);

            OutboxMessage::record(self::EVENT_MEMBER_ROLE_CHANGED, $this->eventData($organization, $owner->user, OrganizationRole::Admin) + [
                'previous_role' => OrganizationRole::Owner->value,
            ]);
            OutboxMessage::record(self::EVENT_MEMBER_ROLE_CHANGED, $this->eventData($organization, $target->user, OrganizationRole::Owner) + [
                'previous_role' => $previousTarget->value,
            ]);
        });
    }

    private function endMembership(Organization $organization, OrganizationMembership $membership, MembershipEndReason $reason): void
    {
        $membership->update(['ended_at' => now(), 'end_reason' => $reason]);

        OutboxMessage::record(self::EVENT_MEMBER_REMOVED, $this->eventData($organization, $membership->user, $membership->role) + [
            'reason' => $reason->value,
        ]);
    }

    /** @throws ValidationException */
    private function assertOpen(OrganizationInvitation $invitation): void
    {
        $message = match (true) {
            ! $invitation->organization->isActive() => 'Esta organização foi desativada.',
            $invitation->effectiveStatus() === InvitationStatus::Expired => 'Este convite expirou. Peça um novo convite.',
            $invitation->status !== InvitationStatus::Pending => 'Este convite não está mais pendente.',
            default => null,
        };

        if ($message !== null) {
            throw ValidationException::withMessages(['invitation' => $message]);
        }
    }

    /**
     * Event data for Notification (recipient = the affected user). Never CPF,
     * OAB, password or tokens.
     *
     * @return array<string, mixed>
     */
    private function eventData(Organization $organization, User $recipient, OrganizationRole $role): array
    {
        return [
            'organization_id' => $organization->id,
            'organization_name' => $organization->name,
            'user_id' => $recipient->id,
            'recipient_name' => $recipient->name,
            'recipient_email' => $recipient->email,
            'role' => $role->value,
        ];
    }
}
