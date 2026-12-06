import { startCapture } from "./capture.service.js";

export async function createCapture(req, res) {
   try {
        const capture = await createCapture(req.body, req.user.id);

        return res.status(202).json({
            id: capture.id,
            title: capture.title,
            status: capture.status
        });
    } catch (error) {
        if (
            error.message === "Invalid URL." ||
            error.message.includes("not allowed") ||
            error.message.includes("resolve")
        ) {
            return res.status(400).json({
                message: "The provided URL is not allowed."
            });
        }

        return res.status(500).json({
            message: "Unable to create capture."
        });
    }
}
