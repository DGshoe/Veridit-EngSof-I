// Maps the errors of a capture request to the HTTP answer (no I/O: unit tested).

import {
    InsufficientCreditsError,
    CommerceUnavailableError
} from "../credits/credits.client.js";
import { IdentityUnavailableError } from "../identity/identity.client.js";
import { AccessDeniedError } from "../registry/access.js";

/** Invalid input from the client: answered with 400 and this message. */
export class CaptureValidationError extends Error {}

const LOCAL_ADDRESS =
    "Este endereço é local ou de rede interna e não pode ser capturado. Informe o endereço público do site (ex.: https://www.exemplo.com.br).";

// URL check errors (utils/url-security.js) -> message for the user. Says why the URL
// was refused, but never which internal address a host resolves to.
const INVALID_URL_MESSAGES = {
    "URL inválida.": "URL inválida. Informe o endereço completo, com https://.",
    "Apenas URLs HTTP e HTTPS são permitidas.": "Apenas endereços http:// e https:// podem ser capturados.",
    "Invalid URL.": "URL inválida. Informe o endereço completo, com https://.",
    "Only HTTP and HTTPS URLs are allowed.": "Apenas endereços http:// e https:// podem ser capturados.",
    "URLs containing credentials are not allowed.": "Remova usuário e senha do endereço antes de capturar.",
    "Local and internal hosts are not allowed.": LOCAL_ADDRESS,
    "Private or reserved IP addresses are not allowed.": LOCAL_ADDRESS,
    "The host resolves to a private or reserved IP address.": LOCAL_ADDRESS,
    "Unable to resolve the requested host.": "Não encontramos este site. Confira se o endereço está correto."
};

/** @returns {{ status: number, body: object, log: boolean }} log: unexpected, worth logging */
export function captureErrorResponse(error) {
    if (error instanceof CaptureValidationError) {
        return { status: 400, body: { message: error.message }, log: false };
    }

    if (error instanceof AccessDeniedError) {
        return { status: 403, body: { message: error.message }, log: false };
    }

    if (Object.hasOwn(INVALID_URL_MESSAGES, error?.message ?? "")) {
        return {
            status: 400,
            body: { message: INVALID_URL_MESSAGES[error.message], errors: { url: [INVALID_URL_MESSAGES[error.message]] } },
            log: false
        };
    }

    if (error instanceof InsufficientCreditsError) {
        // Same shape as Commerce's 422, so the front-end shows the balance message.
        return {
            status: 422,
            body: { message: "Saldo insuficiente.", errors: { balance: [error.message] } },
            log: false
        };
    }

    if (error instanceof IdentityUnavailableError) {
        return {
            status: 503,
            body: { message: "Não foi possível confirmar seus dados de cadastro agora. Tente novamente." },
            log: true
        };
    }

    if (error instanceof CommerceUnavailableError) {
        return {
            status: 503,
            body: { message: "Não foi possível verificar seus créditos agora. Tente novamente." },
            log: true
        };
    }

    return { status: 500, body: { message: "Não foi possível criar a captura. Tente novamente." }, log: true };
}
