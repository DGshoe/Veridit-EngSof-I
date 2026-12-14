
import test, { beforeEach, afterEach } from "node:test";
import assert from "node:assert/strict";
import {
    chargeCaptureCredits,
    refundCaptureCredits,
    commerceTimeoutMs,
    InsufficientCreditsError,
    CommerceUnavailableError
} from "../src/modules/credits/credits.client.js";

const capture = { id: "cap-1", userId: "user-1", type: "VIDEO" };
const realFetch = globalThis.fetch;
let calls;

function answer(status, body = {}) {
    globalThis.fetch = async (url, options) => {
        calls.push({ url, options });
        return new Response(JSON.stringify(body), { status });
    };
}

beforeEach(() => {
    calls = [];
    process.env.COMMERCE_API_URL = "http://commerce.test/api/v1/";
    process.env.COMMERCE_SERVICE_TOKEN = "service-token";
});

afterEach(() => {
    globalThis.fetch = realFetch;
});

test("charge sends the capture to the internal consume endpoint with the service token", async () => {
    answer(201);

    await chargeCaptureCredits(capture);

    assert.equal(calls[0].url, "http://commerce.test/api/v1/internal/credits/consume");
    assert.equal(calls[0].options.headers["X-Service-Token"], "service-token");
    assert.deepEqual(JSON.parse(calls[0].options.body), {
        user_id: "user-1",
        capture_id: "cap-1",
        capture_type: "video"
    });
});

test("repeated charge (200) is accepted", async () => {
    answer(200);

    await chargeCaptureCredits(capture);
});

test("422 with a balance error is InsufficientCreditsError", async () => {
    answer(422, { errors: { balance: ["Saldo insuficiente."] } });

    await assert.rejects(chargeCaptureCredits(capture), InsufficientCreditsError);
});

test("other Commerce answers are CommerceUnavailableError", async () => {
    answer(500);
    await assert.rejects(chargeCaptureCredits(capture), CommerceUnavailableError);

    answer(401);
    await assert.rejects(chargeCaptureCredits(capture), CommerceUnavailableError);
});

test("network failure is CommerceUnavailableError", async () => {
    globalThis.fetch = async () => {
        throw new Error("timeout");
    };

    await assert.rejects(chargeCaptureCredits(capture), CommerceUnavailableError);
});

test("refund returns true when the credits came back (201 or repeated 200)", async () => {
    answer(201);
    assert.equal(await refundCaptureCredits(capture), true);

    answer(200);
    assert.equal(await refundCaptureCredits(capture), true);
});

test("refund calls the internal refund endpoint; 404 means nothing to refund", async () => {
    answer(404);

    assert.equal(await refundCaptureCredits(capture), false);

    assert.equal(calls[0].url, "http://commerce.test/api/v1/internal/credits/refund");
    assert.deepEqual(JSON.parse(calls[0].options.body), { user_id: "user-1", capture_id: "cap-1" });
});

test("refund failure is CommerceUnavailableError", async () => {
    answer(503);

    await assert.rejects(refundCaptureCredits(capture), CommerceUnavailableError);
});

test("Commerce timeout comes from COMMERCE_TIMEOUT_MS, default 10 s", () => {
    assert.equal(commerceTimeoutMs({}), 10000);
    assert.equal(commerceTimeoutMs({ COMMERCE_TIMEOUT_MS: "15000" }), 15000);
    assert.equal(commerceTimeoutMs({ COMMERCE_TIMEOUT_MS: "-1" }), 10000);
});
