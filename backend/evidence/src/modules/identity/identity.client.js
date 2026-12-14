// Requester data for the report and the e-mails (REQ10/11/14): read from Identity's
// GET /me with the user's own token, like Commerce does for billing (ADR-011/012).

export class IdentityUnavailableError extends Error {}

function identityUrl() {
    const url = process.env.IDENTITY_API_URL?.trim().replace(/\/$/, "");

    if (!url) {
        throw new IdentityUnavailableError("IDENTITY_API_URL is not configured.");
    }

    return url;
}

/**
 * ADR-013/014 — CURRENT membership of a user in an organization, from Identity's
 * internal contract (the "orgs" claim of the JWT may be minutes old).
 * Same IDENTITY_SERVICE_TOKEN Commerce uses for this contract.
 *
 * @returns {Promise<{ organizationId: string, organizationName: string, role: string }|null>}
 *   null when there is no active membership (or the organization is deactivated)
 */
export async function fetchMembership(organizationId, userId) {
    const token = process.env.IDENTITY_SERVICE_TOKEN?.trim();

    if (!token) {
        throw new IdentityUnavailableError("IDENTITY_SERVICE_TOKEN is not configured.");
    }

    let response;

    try {
        response = await fetch(
            `${identityUrl()}/internal/organizations/${encodeURIComponent(organizationId)}/members/${encodeURIComponent(userId)}`,
            {
                headers: { Accept: "application/json", "X-Service-Token": token },
                signal: AbortSignal.timeout(Number(process.env.IDENTITY_TIMEOUT_MS) || 10000)
            }
        );
    } catch (error) {
        throw new IdentityUnavailableError(`Identity is unreachable: ${error.message}`);
    }

    if (response.status === 404) {
        return null;
    }

    const data = (await response.json().catch(() => ({})))?.data;

    if (!response.ok || data?.organization?.id !== organizationId || data?.user_id !== userId
        || !data?.role || data?.organization?.status !== "ativa") {
        throw new IdentityUnavailableError(`Identity answered ${response.status} to the membership check.`);
    }

    return {
        organizationId,
        organizationName: String(data.organization.name).slice(0, 150),
        role: String(data.role)
    };
}

/** @returns {Promise<{ name: string, email: string, oab: string|null }>} */
export async function fetchRequester(userId, token) {
    let response;

    try {
        response = await fetch(`${identityUrl()}/me`, {
            headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
            signal: AbortSignal.timeout(Number(process.env.IDENTITY_TIMEOUT_MS) || 10000)
        });
    } catch (error) {
        throw new IdentityUnavailableError(`Identity is unreachable: ${error.message}`);
    }

    const body = await response.json().catch(() => ({}));
    const data = body?.data;

    if (!response.ok || !data || data.id !== userId || !data.name || !data.email) {
        throw new IdentityUnavailableError(`Identity answered ${response.status} to /me.`);
    }

    return {
        name: String(data.name).slice(0, 150),
        email: String(data.email).slice(0, 150),
        oab: data.oab ? String(data.oab).slice(0, 30) : null
    };
}
