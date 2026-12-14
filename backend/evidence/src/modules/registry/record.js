// Pure helpers of a capture record (REQ14/15): names, hashes, metadata, checksums.

import crypto from "node:crypto";

export const TIMEZONE = "America/Sao_Paulo";

/** Short code shown to the user (first block of the UUID), like Commerce's order code. */
export function recordCode(captureId) {
    return String(captureId).split("-")[0].toUpperCase();
}

export function sha256(buffer) {
    return crypto.createHash("sha256").update(buffer).digest("hex");
}

/** "13/10/2026, 14:02:11" in Brasília time. */
export function formatDateTime(value) {
    if (!value) return "—";

    return new Date(value).toLocaleString("pt-BR", { timeZone: TIMEZONE });
}

export function formatBytes(value) {
    const bytes = Number(value);

    if (!Number.isFinite(bytes)) return "—";
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace(".", ",")} KB`;

    return `${(bytes / (1024 * 1024)).toFixed(1).replace(".", ",")} MB`;
}

export const FORMAT_LABELS = {
    IMAGE: "Captura de tela (página inteira)",
    VIDEO: "Vídeo de navegação"
};

/** metadados.json: everything needed to reproduce and check the collection. */
export function buildMetadata(capture, environment) {
    return {
        registro: recordCode(capture.id),
        captura_id: capture.id,
        titulo: capture.title,
        formato: capture.type === "VIDEO" ? "video" : "imagem",
        url_solicitada: capture.url,
        url_final: environment.finalUrl,
        ip_do_servidor: environment.serverIp,
        navegador: environment.browserVersion,
        resolucao: `${environment.viewport.width}x${environment.viewport.height}`,
        inicio_da_coleta: new Date(environment.startedAt).toISOString(),
        fim_da_coleta: new Date(environment.finishedAt).toISOString(),
        fuso_horario: TIMEZONE,
        solicitante: {
            nome: capture.requesterName,
            email: capture.requesterEmail,
            oab: capture.requesterOab || null
        },
        coletado_por: "Veridit Evidence Service"
    };
}

/** SHA256SUMS.txt in the format of "sha256sum -c". */
export function checksumsFile(files) {
    return files.map((file) => `${file.sha256}  ${file.name}`).join("\n") + "\n";
}
