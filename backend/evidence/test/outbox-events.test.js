
import test from "node:test";
import assert from "node:assert/strict";
import {
    CONTRACT_VERSION,
    EVENT_TYPES,
    captureCompletedData,
    captureFailedData,
    deliveryOutcome,
    envelope
} from "../src/modules/outbox/outbox.events.js";

const capture = {
    id: "3e03a1be-a9cf-431d-a411-ec5b497086f3",
    userId: "9b1c2d3e-0000-4000-8000-000000000001",
    requesterName: "Maria Souza",
    requesterEmail: "maria@exemplo.com",
    title: "Página institucional",
    url: "https://example.com/",
    type: "VIDEO",
    sha256: "a".repeat(64),
    finishedAt: new Date("2026-12-12T17:02:17Z")
};

test("completed event carries recipient, capture and hash", () => {
    assert.deepEqual(captureCompletedData(capture), {
        capture_id: capture.id,
        user_id: capture.userId,
        recipient_name: "Maria Souza",
        recipient_email: "maria@exemplo.com",
        title: "Página institucional",
        url: "https://example.com/",
        capture_type: "video",
        sha256: "a".repeat(64),
        completed_at: "2026-12-12T17:02:17.000Z"
    });
});

test("failed event says whether credits were refunded", () => {
    const data = captureFailedData({ ...capture, type: "IMAGE" }, true);

    assert.equal(data.capture_type, "imagem");
    assert.equal(data.credits_refunded, true);
    assert.equal(data.failed_at, "2026-12-12T17:02:17.000Z");
    assert.equal(captureFailedData(capture, false).credits_refunded, false);
});

test("envelope follows contract v1", () => {
    const message = {
        id: "01a1ea0c-5f3e-4d21-9a52-0b5f7c1d2e3f",
        type: EVENT_TYPES.CAPTURE_COMPLETED,
        occurredAt: new Date("2026-12-12T17:02:18Z"),
        payload: { capture_id: capture.id }
    };

    assert.deepEqual(envelope(message), {
        event_id: message.id,
        type: "evidence.capture.completed",
        version: CONTRACT_VERSION,
        source: "evidence",
        occurred_at: "2026-12-12T17:02:18.000Z",
        data: { capture_id: capture.id }
    });
});

test("delivery outcome: accepted, permanent refusal or retry", () => {
    assert.equal(deliveryOutcome(202), "published");
    assert.equal(deliveryOutcome(200), "published");
    assert.equal(deliveryOutcome(422), "discarded");
    assert.equal(deliveryOutcome(403), "discarded");
    assert.equal(deliveryOutcome(401), "retry");
    assert.equal(deliveryOutcome(429), "retry");
    assert.equal(deliveryOutcome(408), "retry");
    assert.equal(deliveryOutcome(500), "retry");
    assert.equal(deliveryOutcome(503), "retry");
});
