
import {
    listCaptures,
    getCaptureById,
    getCaptureDownload
} from "./registry.service.js";

const validStatuses = [
    "PENDING",
    "PROCESSING",
    "COMPLETED",
    "FAILED"
];

const validTypes = ["IMAGE", "VIDEO"];

export async function getCaptures(req, res) {
    try {
        const { status, type, page, limit } = req.query;

        if (status && !validStatuses.includes(status)) {
            return res.status(400).json({
                message: "Status inválido."
            });
        }

        if (type && !validTypes.includes(type)) {
            return res.status(400).json({
                message: "Tipo de captura inválido."
            });
        }

        const result = await listCaptures(req.user.id, {
            status,
            type,
            page,
            limit
        });

        return res.status(200).json({
            data: result.captures,
            pagination: result.pagination
        });
    } catch (error) {
        console.error("Erro ao listar capturas:", error);

        return res.status(500).json({
            message: "Erro ao consultar capturas."
        });
    }
}

export async function getCapture(req, res) {
    try {
        const capture = await getCaptureById(
            req.params.id,
            req.user.id
        );

        if (!capture) {
            return res.status(404).json({
                message: "Captura não encontrada."
            });
        }

        const {
            id,
            title,
            url,
            type,
            status,
            fileName,
            mimeType,
            fileSize,
            startedAt,
            finishedAt,
            createdAt,
            updatedAt
        } = capture;

        return res.status(200).json({
            data: {
                id,
                title,
                url,
                type,
                status,
                fileName,
                mimeType,
                fileSize,
                startedAt,
                finishedAt,
                createdAt,
                updatedAt
            }
        });
    } catch (error) {
        console.error("Erro ao consultar captura:", error);

        return res.status(500).json({
            message: "Erro ao consultar captura."
        });
    }
}

export async function downloadCapture(req, res) {
    try {
        const result = await getCaptureDownload(
            req.params.id,
            req.user.id
        );

        if (!result) {
            return res.status(404).json({
                message: "Captura não encontrada."
            });
        }

        if (result.unavailable) {
            return res.status(409).json({
                message: "O arquivo ainda não está disponível para download."
            });
        }

        return res.status(200).json({
            data: result
        });
    } catch (error) {
        console.error("Erro ao gerar URL de download:", error);

        return res.status(500).json({
            message: "Não foi possível gerar o link de download."
        });
    }
}
