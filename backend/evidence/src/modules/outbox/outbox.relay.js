// Outbox (ADR-011): events are written in the same transaction as the capture
// status, then pushed to Notification (POST /api/v1/internal/events). At-least-once:
// Notification's inbox deduplicates by event_id.

import { Op } from "sequelize";
import OutboxMessage from "../../models/OutboxMessage.js";
import { deliveryOutcome, envelope } from "./outbox.events.js";

const REQUEST_TIMEOUT_MS = 10000;

function notificationConfig() {
    const baseUrl = process.env.NOTIFICATION_URL?.trim().replace(/\/$/, "");
    const token = process.env.NOTIFICATION_SERVICE_TOKEN?.trim();

    return baseUrl && token ? { baseUrl, token } : null;
}

/** Records an event; pass the transaction that changes the capture. */
export function recordEvent(type, payload, transaction) {
    return OutboxMessage.create(
        { type, payload, occurredAt: new Date() },
        { transaction }
    );
}

async function deliver(message, config) {
    await message.increment("attempts");

    let status;

    try {
        const response = await fetch(`${config.baseUrl}/api/v1/internal/events`, {
            method: "POST",
            headers: {
                Accept: "application/json",
                "Content-Type": "application/json",
                "X-Service-Token": config.token
            },
            body: JSON.stringify(envelope(message)),
            signal: AbortSignal.timeout(REQUEST_TIMEOUT_MS)
        });
        status = response.status;
    } catch (error) {
        await message.update({ lastError: `Notification indisponível: ${error.name}`.slice(0, 255) });
        return;
    }

    const outcome = deliveryOutcome(status);

    if (outcome === "published") {
        await message.update({ publishedAt: new Date(), lastError: null });
    } else if (outcome === "discarded") {
        console.warn(`Outbox event ${message.id} (${message.type}) refused by Notification: HTTP ${status}`);
        await message.update({ publishedAt: new Date(), lastError: `descartado: HTTP ${status}` });
    } else {
        await message.update({ lastError: `Notification respondeu HTTP ${status}` });
    }
}

/** Publishes pending events, oldest first. Without NOTIFICATION_URL/TOKEN they stay pending. */
export async function relayPending(limit = 50) {
    const config = notificationConfig();

    if (!config) return 0;

    const pending = await OutboxMessage.findAll({
        where: { publishedAt: { [Op.is]: null } },
        order: [["occurredAt", "ASC"]],
        limit
    });

    for (const message of pending) {
        await deliver(message, config);
    }

    return pending.length;
}

/** Never throws: a failed relay is retried by the periodic run. */
export async function relayPendingOrLog() {
    try {
        await relayPending();
    } catch (error) {
        console.error("Outbox relay failed:", error.message);
    }
}
