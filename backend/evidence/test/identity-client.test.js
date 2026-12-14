
import test, { beforeEach, afterEach } from "node:test";
import assert from "node:assert/strict";
import { fetchMembership, fetchRequester, IdentityUnavailableError } from "../src/modules/identity/identity.client.js";

const realFetch = globalThis.fetch;
const userId = "9b1c2d3e-0000-4000-8000-000000000001";
let calls;

function answer(status, data) {
    globalThis.fetch = async (url, options) => {
        calls.push({ url, options });
        return new Response(JSON.stringify({ data }), { status });
    };
}

beforeEach(() => {
    calls = [];
    process.env.IDENTITY_API_URL = "http://identity.test/api/v1/";
    process.env.IDENTITY_SERVICE_TOKEN = "identity-service-token";
});

const ORG = "11111111-1111-4111-8111-111111111111";

test("membership comes from the internal contract with the service token", async () => {
    answer(200, { organization: { id: ORG, name: "Souza & Lima", status: "ativa" }, user_id: userId, role: "membro", user: { name: "M", email: "m@x.com" } });

    assert.deepEqual(await fetchMembership(ORG, userId), { organizationId: ORG, organizationName: "Souza & Lima", role: "membro" });
    assert.equal(calls[0].url, `http://identity.test/api/v1/internal/organizations/${ORG}/members/${userId}`);
    assert.equal(calls[0].options.headers["X-Service-Token"], "identity-service-token");
});

test("no active membership (404) is null", async () => {
    answer(404, null);

    assert.equal(await fetchMembership(ORG, userId), null);
});

test("membership check fails closed: unexpected answers, other ids or no token", async () => {
    answer(200, { organization: { id: ORG, name: "X", status: "inativa" }, user_id: userId, role: "membro" });
    await assert.rejects(fetchMembership(ORG, userId), IdentityUnavailableError);

    answer(200, { organization: { id: ORG, name: "X", status: "ativa" }, user_id: "outro", role: "membro" });
    await assert.rejects(fetchMembership(ORG, userId), IdentityUnavailableError);

    answer(500, null);
    await assert.rejects(fetchMembership(ORG, userId), IdentityUnavailableError);

    delete process.env.IDENTITY_SERVICE_TOKEN;
    await assert.rejects(fetchMembership(ORG, userId), /IDENTITY_SERVICE_TOKEN/);
});

afterEach(() => {
    globalThis.fetch = realFetch;
});

test("reads name, e-mail and OAB from /me with the user's token", async () => {
    answer(200, { id: userId, name: "Maria Souza", email: "maria@exemplo.com", oab: "123456/BA", cpf: "***.982.247-**" });

    const requester = await fetchRequester(userId, "user-jwt");

    assert.deepEqual(requester, { name: "Maria Souza", email: "maria@exemplo.com", oab: "123456/BA" });
    assert.equal(calls[0].url, "http://identity.test/api/v1/me");
    assert.equal(calls[0].options.headers.Authorization, "Bearer user-jwt");
});

test("user without OAB has oab null", async () => {
    answer(200, { id: userId, name: "João", email: "joao@exemplo.com", oab: null });

    assert.equal((await fetchRequester(userId, "t")).oab, null);
});

test("another user's data is refused", async () => {
    answer(200, { id: "00000000-0000-4000-8000-000000000000", name: "X", email: "x@exemplo.com" });

    await assert.rejects(fetchRequester(userId, "t"), IdentityUnavailableError);
});

test("error answers and network failures are IdentityUnavailableError", async () => {
    answer(401, null);
    await assert.rejects(fetchRequester(userId, "t"), IdentityUnavailableError);

    globalThis.fetch = async () => {
        throw new Error("ECONNREFUSED");
    };
    await assert.rejects(fetchRequester(userId, "t"), IdentityUnavailableError);
});
