
import {
    listCaptures,
    getCaptureForUser,
    getArtifactDownload,
    changeCaptureScope,
    InvalidRequestError
} from "./registry.service.js";
import { AccessDeniedError } from "./access.js";
import { IdentityUnavailableError } from "../identity/identity.client.js";

const validStatuses = [
    "PENDING",
    "PROCESSING",
    "COMPLETED",
    "FAILED"
];

const validTypes = ["IMAGE", "VIDEO"];

/** Errors shared by every registry endpoint; null when unexpected (500). */
function knownError(error) {
    if (error instanceof InvalidRequestError) {
        return { status: 400, message: error.message };
    }

    if (error instanceof AccessDeniedError) {
        return { status: 403, message: error.message };
    }

    if (error instanceof IdentityUnavailableError) {
        console.error("Identity unavailable:", error.message);

        return { status: 503, message: "Não foi possível confirmar seu vínculo com a organização agora. Tente novamente." };
    }

    return null;
}

function fail(res, error, logMessage, message) {
    const known = knownError(error);

    if (known) {
        return res.status(known.status).json({ message: known.message });
    }

    console.error(logMessage, error);

    return res.status(500).json({ message });
}

export async function getCaptures(req, res) {
    try {
        const { status, type, page, limit, organization_id: organizationId } = req.query;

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
            limit,
            organizationId
        });

        return res.status(200).json({
            data: result.captures,
            pagination: result.pagination
        });
    } catch (error) {
        return fail(res, error, "Erro ao listar capturas:", "Erro ao consultar capturas.");
    }
}

export async function getCapture(req, res) {
    try {
        const capture = await getCaptureForUser(req.params.id, req.user.id);

        if (!capture) {
            return res.status(404).json({
                message: "Captura não encontrada."
            });
        }

        return res.status(200).json({ data: capture });
    } catch (error) {
        return fail(res, error, "Erro ao consultar captura:", "Erro ao consultar captura.");
    }
}

/** PATCH /captures/:id/scope { organization_id: uuid | null } — ADR-014 sharing. */
export async function updateCaptureScope(req, res) {
    try {
        if (!req.body || !("organization_id" in req.body)) {
            return res.status(400).json({
                message: "Informe organization_id (id da organização, ou null para deixar o registro pessoal)."
            });
        }

        const capture = await changeCaptureScope(req.params.id, req.user.id, req.body.organization_id);

        if (!capture) {
            return res.status(404).json({
                message: "Captura não encontrada."
            });
        }

        return res.status(200).json({
            data: capture,
            message: capture.organization
                ? `Registro compartilhado com ${capture.organization.name}.`
                : "O registro agora é pessoal."
        });
    } catch (error) {
        return fail(res, error, "Erro ao mudar o compartilhamento:", "Não foi possível mudar o compartilhamento.");
    }
}

const UNAVAILABLE_MESSAGES = {
    capture: "O arquivo ainda não está disponível para download.",
    report: "O relatório ainda não está disponível.",
    package: "O pacote .zip ainda não está disponível."
};

/** GET /captures/:id/download | /report | /package → short-lived signed URL. */
function artifactHandler(artifact) {
    return async function (req, res) {
        try {
            const result = await getArtifactDownload(
                req.params.id,
                req.user.id,
                artifact
            );

            if (!result) {
                return res.status(404).json({
                    message: "Captura não encontrada."
                });
            }

            if (result.unavailable) {
                return res.status(409).json({
                    message: UNAVAILABLE_MESSAGES[artifact]
                });
            }

            return res.status(200).json({
                data: result
            });
        } catch (error) {
            return fail(res, error, "Erro ao gerar URL de download:", "Não foi possível gerar o link de download.");
        }
    };
}

export const downloadCapture = artifactHandler("capture");
export const downloadReport = artifactHandler("report");
export const downloadPackage = artifactHandler("package");
