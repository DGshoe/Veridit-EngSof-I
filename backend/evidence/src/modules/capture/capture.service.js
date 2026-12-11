
import Capture from "../../models/Capture.js";
import { captureQueue } from "../../config/queue.js";
import { validatePublicHttpUrl } from "../../utils/url-security.js";
import {
    chargeCaptureCredits,
    refundCreditsOrLog,
    InsufficientCreditsError
} from "../credits/credits.client.js";

const CAPTURE_TYPES = ["IMAGE", "VIDEO"];

export async function startCapture(data) {
    let parsedUrl;



    try {
        parsedUrl = new URL(data.url);
    } catch {
        throw new Error("URL inválida.");
    }

    await validatePublicHttpUrl(parsedUrl);

    if (!CAPTURE_TYPES.includes(data.type)) {
        throw new Error("Tipo de captura inválido.");
    }

    if (!["http:", "https:"].includes(parsedUrl.protocol)) {
        throw new Error("Apenas URLs HTTP e HTTPS são permitidas.");
    }

    const capture = await Capture.create({
        userId: data.userId,
        title: data.title,
        url: parsedUrl.toString(),
        type: data.type,
        status: "PENDING"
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
