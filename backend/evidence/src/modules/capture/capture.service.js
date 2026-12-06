
import Capture from "../../models/Capture.js";

export async function startCapture(data) {
    let parsedUrl;

    try {
        parsedUrl = new URL(data.url);
    } catch {
        throw new Error("URL inválida.");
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

    return capture;
}
