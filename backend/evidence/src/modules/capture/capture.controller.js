
import { startCapture } from "./capture.service.js";
import { captureErrorResponse } from "./capture.errors.js";

export async function createCapture(req, res) {
    try {
        const capture = await startCapture({
            ...req.body,
            userId: req.user.id,
            token: req.user.token
        });

        return res.status(202).json({
            id: capture.id,
            title: capture.title,
            status: capture.status
        });
    } catch (error) {
        const { status, body, log } = captureErrorResponse(error);

        if (log) {
            console.error("Unable to create capture:", error);
        }

        return res.status(status).json(body);
    }
}
