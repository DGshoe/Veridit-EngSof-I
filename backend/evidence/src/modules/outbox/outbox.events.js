// Domain events of Evidence (REQ10/11) and the rules of their delivery to
// Notification (ADR-010/011). Pure functions: unit tested.

export const CONTRACT_VERSION = 1;

export const EVENT_TYPES = {
    CAPTURE_COMPLETED: "evidence.capture.completed",
    CAPTURE_FAILED: "evidence.capture.failed"
};

function common(capture) {
    return {
        capture_id: capture.id,
        user_id: capture.userId,
        recipient_name: capture.requesterName,
        recipient_email: capture.requesterEmail,
        title: capture.title,
        url: capture.url,
        capture_type: capture.type === "VIDEO" ? "video" : "imagem"
    };
}

/** Data of "evidence.capture.completed": the record is ready (files, report, .zip). */
export function captureCompletedData(capture) {
    return {
        ...common(capture),
        sha256: capture.sha256,
        completed_at: new Date(capture.finishedAt).toISOString()
    };
}

/** Data of "evidence.capture.failed": nothing was recorded; credits_refunded says if the credits came back. */
export function captureFailedData(capture, creditsRefunded) {
    return {
        ...common(capture),
        credits_refunded: Boolean(creditsRefunded),
        failed_at: new Date(capture.finishedAt || Date.now()).toISOString()
    };
}

/** Envelope v1, the same contract Commerce and Identity use. */
export function envelope(message) {
    return {
        event_id: message.id,
        type: message.type,
        version: CONTRACT_VERSION,
        source: "evidence",
        occurred_at: new Date(message.occurredAt).toISOString(),
        data: message.payload
    };
}

/**
 * What to do with Notification's answer:
 * - published: accepted (202) or already received (200);
 * - discarded: permanent refusal (contract not supported); retrying would never work;
 * - retry: temporary (network, 5xx, 401 token not configured yet, 408, 429).
 */
export function deliveryOutcome(status) {
    if (status >= 200 && status < 300) return "published";
    if (status >= 400 && status < 500 && ![401, 408, 429].includes(status)) return "discarded";

    return "retry";
}
