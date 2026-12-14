
import test from "node:test";
import assert from "node:assert/strict";
import {
    CaptureValidationError,
    captureErrorResponse
} from "../src/modules/capture/capture.errors.js";
import {
    InsufficientCreditsError,
    CommerceUnavailableError
} from "../src/modules/credits/credits.client.js";
import { IdentityUnavailableError } from "../src/modules/identity/identity.client.js";
import { AccessDeniedError } from "../src/modules/registry/access.js";

test("invalid capture type is 400 with its message", () => {
    const result = captureErrorResponse(new CaptureValidationError("Tipo de captura inválido. Use IMAGE ou VIDEO."));

    assert.equal(result.status, 400);
    assert.equal(result.body.message, "Tipo de captura inválido. Use IMAGE ou VIDEO.");
    assert.equal(result.log, false);
});

test("blocked internal URL is 400 with a Portuguese reason, no resolved address", () => {
    const result = captureErrorResponse(new Error("The host resolves to a private or reserved IP address."));

    assert.equal(result.status, 400);
    assert.match(result.body.message, /local ou de rede interna/);
    assert.deepEqual(result.body.errors.url, [result.body.message]);
    assert.doesNotMatch(result.body.message, /\d+\.\d+\.\d+\.\d+/);
});

test("unknown host is 400 asking to check the address", () => {
    const result = captureErrorResponse(new Error("Unable to resolve the requested host."));

    assert.equal(result.status, 400);
    assert.match(result.body.message, /Não encontramos este site/);
});

test("insufficient balance is 422 with the balance error", () => {
    const result = captureErrorResponse(new InsufficientCreditsError("Saldo insuficiente: necessário 2, disponível 1."));

    assert.equal(result.status, 422);
    assert.equal(result.body.message, "Saldo insuficiente.");
    assert.deepEqual(result.body.errors.balance, ["Saldo insuficiente: necessário 2, disponível 1."]);
});

test("Commerce unavailable is 503", () => {
    const result = captureErrorResponse(new CommerceUnavailableError("Commerce is unreachable: timeout"));

    assert.equal(result.status, 503);
    assert.equal(result.log, true);
});

test("Identity unavailable is 503 (requester data is required)", () => {
    const result = captureErrorResponse(new IdentityUnavailableError("Identity answered 500 to /me."));

    assert.equal(result.status, 503);
    assert.match(result.body.message, /dados de cadastro/);
});

test("not a member of the chosen organization is 403", () => {
    const result = captureErrorResponse(new AccessDeniedError("Você não é membro ativo desta organização."));

    assert.equal(result.status, 403);
    assert.equal(result.body.message, "Você não é membro ativo desta organização.");
});

test("unexpected errors are 500 and logged", () => {
    const result = captureErrorResponse(new Error("boom"));

    assert.equal(result.status, 500);
    assert.equal(result.body.message, "Não foi possível criar a captura. Tente novamente.");
    assert.equal(result.log, true);
});
