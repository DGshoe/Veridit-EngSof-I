import { startCapture } from "./capture.service.js";

export async function createCapture(req, res) {
    try {
        const { title, url, type } = req.body;

        if (!title || !url || !type) {
            return res.status(400).json({
                message: "Título, URL e tipo são obrigatórios."
            });
        }

        if (!["IMAGE", "VIDEO"].includes(type)) {
            return res.status(400).json({
                message: "Tipo de captura inválido."
            });
        }

        const capture = await startCapture({
             userId: req.user.id,
            title,
            url,
            type
        });

        return res.status(202).json({
            message: "Captura adicionada à fila de processamento.",
            data: {
                id: capture.id,
                title: capture.title,
                status: capture.status
            }
        });

    } catch (error) {
        return res.status(500).json({
            message: error.message
        });
    }
}
