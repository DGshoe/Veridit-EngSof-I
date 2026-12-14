// ADR-014 — who can see a record and who can change its sharing (pure rules, unit tested).
// "membership" is the CURRENT membership of the user in the record's organization,
// read from Identity (null = not an active member).

export const MANAGER_ROLES = ["proprietario", "administrador"];

export class AccessDeniedError extends Error {}

export const isManager = (membership) => Boolean(membership && MANAGER_ROLES.includes(membership.role));

const isOwner = (capture, userId) => capture.userId === userId;

/** The creator always sees the record; an active member sees the records shared with the organization. */
export function canView(capture, userId, membership) {
    if (isOwner(capture, userId)) return true;

    return Boolean(
        capture.organizationId &&
        membership &&
        membership.organizationId === capture.organizationId
    );
}

/** Creator, or proprietário/administrador of the organization the record is shared with. */
export function canChangeScope(capture, userId, membership) {
    if (isOwner(capture, userId)) return true;

    return Boolean(
        capture.organizationId &&
        membership?.organizationId === capture.organizationId &&
        isManager(membership)
    );
}

/**
 * Checks a sharing change. targetMembership: the actor's membership in the target
 * organization (null when the target is "personal" or the actor is not a member).
 * Throws AccessDeniedError with the message for the user.
 */
export function assertScopeChange(capture, userId, currentMembership, targetOrganizationId, targetMembership) {
    if (!canChangeScope(capture, userId, currentMembership)) {
        throw new AccessDeniedError(
            "Só quem criou o registro ou um proprietário/administrador da organização pode mudar o compartilhamento."
        );
    }

    if (targetOrganizationId && targetMembership?.organizationId !== targetOrganizationId) {
        throw new AccessDeniedError("Você não é membro ativo da organização escolhida.");
    }
}
