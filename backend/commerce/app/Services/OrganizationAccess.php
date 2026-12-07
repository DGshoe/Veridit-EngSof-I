<?php

namespace App\Services;

use App\Exceptions\IdentityUnavailableException;
use App\Exceptions\OrganizationAccessDeniedException;
use Illuminate\Validation\ValidationException;

/**
 * ADR-013/014 — credit sharing between members of the same organization.
 *
 * Organizations own no credits: each member keeps a personal wallet, and any
 * active member may transfer credits to another active member. Membership is
 * always resolved with the CURRENT state in Identity (REST, ADR-011/013),
 * never with Identity's database (ADR-012) nor only with the `orgs` claim of
 * a JWT issued earlier.
 */
class OrganizationAccess
{
    public function __construct(private readonly IdentityClient $identity) {}

    /**
     * Current memberships of both, as Identity reports them now
     * (see IdentityClient::membership for the shape of each one).
     *
     * @return array{sender: array<string, string>, recipient: array<string, string>}
     *
     * @throws OrganizationAccessDeniedException sender is not an active member (403)
     * @throws ValidationException recipient is not an active member (422)
     * @throws IdentityUnavailableException
     */
    public function assertSameOrganization(string $organizationId, string $senderId, string $recipientId): array
    {
        $sender = $this->identity->membership($organizationId, $senderId);
        if ($sender === null) {
            throw new OrganizationAccessDeniedException;
        }

        $recipient = $this->identity->membership($organizationId, $recipientId);
        if ($recipient === null) {
            throw ValidationException::withMessages([
                'recipient_user_id' => 'O destinatário não é membro ativo desta organização.',
            ]);
        }

        return ['sender' => $sender, 'recipient' => $recipient];
    }
}
