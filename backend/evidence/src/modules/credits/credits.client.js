// Credits contract with Commerce (ADR-011): Evidence never touches Commerce's
// database; it calls the internal endpoints with the shared service token.

const COMMERCE_TYPES = {
    IMAGE: "imagem",
    VIDEO: "video"
};

const REQUEST_TIMEOUT_DEFAULT_MS = 10000;

/** COMMERCE_TIMEOUT_MS (default 10 s): a slow answer is treated as Commerce unavailable. */
export function commerceTimeoutMs(env = process.env) {
    const value = Number(env.COMMERCE_TIMEOUT_MS);

    return Number.isFinite(value) && value > 0 ? value : REQUEST_TIMEOUT_DEFAULT_MS;
}

export class InsufficientCreditsError extends Error {}

export class CommerceUnavailableError extends Error {}

function commerceConfig() {
    const baseUrl = process.env.COMMERCE_API_URL?.trim().replace(/\/$/, "");
    const serviceToken = process.env.COMMERCE_SERVICE_TOKEN?.trim();

    if (!baseUrl) {
        throw new Error("COMMERCE_API_URL is not configured.");
    }

    if (!serviceToken) {
        throw new Error("COMMERCE_SERVICE_TOKEN is not configured.");
    }

    return { baseUrl, serviceToken };
}

async function postToCommerce(path, payload) {
    const { baseUrl, serviceToken } = commerceConfig();

    try {
        const response = await fetch(`${baseUrl}${path}`, {
            method: "POST",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-Service-Token": serviceToken
            },
            body: JSON.stringify(payload),
            signal: AbortSignal.timeout(commerceTimeoutMs())
        });

        const body = await response.json().catch(() => ({}));

        return { status: response.status, body };
    } catch (error) {
        throw new CommerceUnavailableError(`Commerce is unreachable: ${error.message}`);
    }
}

/** Debits the capture cost. Idempotent by capture id on Commerce's side. */
export async function chargeCaptureCredits(capture) {
    const captureType = COMMERCE_TYPES[capture.type];

    if (!captureType) {
        throw new Error(`Unsupported capture type: ${capture.type}`);
    }

    const { status, body } = await postToCommerce("/internal/credits/consume", {
        user_id: capture.userId,
        capture_id: capture.id,
        capture_type: captureType
    });

    if (status === 200 || status === 201) return;

    const balanceError = body.errors?.balance?.[0];

    if (status === 422 && balanceError) {
        throw new InsufficientCreditsError(balanceError);
    }

    throw new CommerceUnavailableError(`Commerce answered ${status} to the credit charge.`);
}

/**
 * Gives back the credits of a failed capture (ADR-03).
 * @returns {Promise<boolean>} true when credits were (or had already been) refunded;
 *   false when nothing had been charged (404).
 */
export async function refundCaptureCredits(capture) {
    const { status } = await postToCommerce("/internal/credits/refund", {
        user_id: capture.userId,
        capture_id: capture.id
    });

    if (status === 200 || status === 201) return true;
    if (status === 404) return false;

    throw new CommerceUnavailableError(`Commerce answered ${status} to the credit refund.`);
}

/** For failure paths that must not throw again: a refund that fails is logged (returns false). */
export async function refundCreditsOrLog(capture) {
    try {
        return await refundCaptureCredits(capture);
    } catch (error) {
        // No automatic retry: the log is the trail to refund by hand.
        console.error(`Unable to refund the credits of capture ${capture.id}:`, error.message);
        return false;
    }
}
