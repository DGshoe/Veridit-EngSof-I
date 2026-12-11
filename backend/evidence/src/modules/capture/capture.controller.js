
import { startCapture } from "./capture.service.js";
import {
    InsufficientCreditsError,
    CommerceUnavailableError
} from "../credits/credits.client.js";

export async function createCapture(req, res) {
    try {
        const capture = await startCapture({
            ...req.body,
            userId: req.user.id
        });

        return res.status(202).json({
            id: capture.id,
            title: capture.title,
            status: capture.status
        });
    } catch (error) {
        const invalidUrlMessages = [
            "URL inválida.",
            "Apenas URLs HTTP e HTTPS são permitidas.",
            "Invalid URL.",
            "Only HTTP and HTTPS URLs are allowed.",
            "URLs containing credentials are not allowed.",
            "Local and internal hosts are not allowed.",
            "Private or reserved IP addresses are not allowed.",
            "The host resolves to a private or reserved IP address.",
            "Unable to resolve the requested host."
        ];

        if (invalidUrlMessages.includes(error.message)) {
            return res.status(400).json({
                message: "The provided URL is not allowed."
            });
        }

        console.error("Unable to create capture:", error);

        return res.status(500).json({
            message: "Unable to create capture."
        });
    }
}
