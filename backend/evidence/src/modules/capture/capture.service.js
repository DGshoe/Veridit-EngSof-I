
import Capture from "../../models/Capture.js";
import { captureQueue } from "../../config/queue.js";
import { validatePublicHttpUrl } from "../../utils/url-security.js";

export async function startCapture(data) {
    let parsedUrl;



    try {
        parsedUrl = new URL(data.url);
    } catch {
        throw new Error("URL inválida.");
    }

    await validatePublicHttpUrl(parsedUrl);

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

        throw error;
    }

    return capture;
}
