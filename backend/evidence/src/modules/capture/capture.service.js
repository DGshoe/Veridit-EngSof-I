
import Capture from "../../models/Capture.js";
import { captureQueue } from "../../config/queue.js";
import { validatePublicHttpUrl } from "../../utils/url-security.js";
import {
    chargeCaptureCredits,
    refundCreditsOrLog,
    InsufficientCreditsError
} from "../credits/credits.client.js";

import { fetchMembership, fetchRequester } from "../identity/identity.client.js";
import { AccessDeniedError } from "../registry/access.js";
import { isUuid } from "../registry/registry.service.js";
import { CaptureValidationError } from "./capture.errors.js";
import { CAPTURE_FORMATS } from "./capture.policy.js";

const CAPTURE_TYPES = Object.keys(CAPTURE_FORMATS);

export async function startCapture(data) {
    let parsedUrl;



    try {
        parsedUrl = new URL(data.url);
    } catch {
        throw new Error("URL inválida.");
    }

    await validatePublicHttpUrl(parsedUrl);

    if (!CAPTURE_TYPES.includes(data.type)) {
        throw new CaptureValidationError("Tipo de captura inválido. Use IMAGE ou VIDEO.");
    }

    if (!["http:", "https:"].includes(parsedUrl.protocol)) {
        throw new Error("Apenas URLs HTTP e HTTPS são permitidas.");
    }

    const title = typeof data.title === "string" ? data.title.trim() : "";

    if (!title || title.length > 255) {
        throw new CaptureValidationError("Informe um título de até 255 caracteres.");
    }

    // ADR-014: optional sharing with an organization the user is an active member of.
    // The credits still come from the creator's own wallet (the organization has no wallet).
    let organization = null;
    const organizationId = data.organization_id ?? null;

    if (organizationId !== null) {
        if (!isUuid(organizationId)) {
            throw new CaptureValidationError("Organização inválida.");
        }

        organization = await fetchMembership(organizationId, data.userId);

        if (!organization) {
            throw new AccessDeniedError("Você não é membro ativo desta organização.");
        }
    }

    // Before charging: without the requester there is no report nor e-mail.
    const requester = await fetchRequester(data.userId, data.token);

    const capture = await Capture.create({
        userId: data.userId,
        title,
        url: parsedUrl.toString(),
        type: data.type,
        status: "PENDING",
        requesterName: requester.name,
        requesterEmail: requester.email,
        requesterOab: requester.oab,
        organizationId: organization?.organizationId ?? null,
        organizationName: organization?.organizationName ?? null
    });

    await chargeCredits(capture);

    try {
        await captureQueue.add(
            "process-capture",
            {
                captureId: capture.id
            },
            {
                jobId: capture.id
            }
        );
    } catch (error) {
        await capture.update({
            status: "FAILED",
            finishedAt: new Date()
        });

        await refundCreditsOrLog(capture);

        throw error;
    }

    return capture;
}

async function chargeCredits(capture) {
    try {
        await chargeCaptureCredits(capture);
    } catch (error) {
        if (error instanceof InsufficientCreditsError) {
            // Nothing was debited: the capture never existed for the user.
            await capture.destroy();
            throw error;
        }

        // Commerce may have debited before failing to answer: keep the record and refund.
        await capture.update({
            status: "FAILED",
            finishedAt: new Date()
        });
        await refundCreditsOrLog(capture);

        throw error;
    }
}
