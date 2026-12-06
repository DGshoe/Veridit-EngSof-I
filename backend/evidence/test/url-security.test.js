
import test from "node:test";
import assert from "node:assert/strict";
import { validatePublicHttpUrl } from "../src/utils/url-security.js";

test("accepts a public IPv4 address", async () => {
    const result = await validatePublicHttpUrl("https://8.8.8.8");

    assert.equal(result.protocol, "https:");
    assert.equal(result.hostname, "8.8.8.8");
});

test("accepts HTTP URLs with public IP addresses", async () => {
    const result = await validatePublicHttpUrl("http://1.1.1.1");

    assert.equal(result.protocol, "http:");
});

test("rejects localhost", async () => {
    await assert.rejects(
        validatePublicHttpUrl("http://localhost:3000"),
        /Local and internal hosts are not allowed/
    );
});

test("rejects local hostnames", async () => {
    await assert.rejects(
        validatePublicHttpUrl("http://service.local"),
        /Local and internal hosts are not allowed/
    );
});

test("rejects internal hostnames", async () => {
    await assert.rejects(
        validatePublicHttpUrl("http://database.internal"),
        /Local and internal hosts are not allowed/
    );
});

test("rejects private IPv4 addresses", async () => {
    const privateAddresses = [
        "http://10.0.0.1",
        "http://172.16.0.1",
        "http://192.168.1.1",
        "http://127.0.0.1"
    ];

    for (const address of privateAddresses) {
        await assert.rejects(
            validatePublicHttpUrl(address),
            /Private or reserved IP addresses are not allowed/
        );
    }
});

test("rejects unsupported URL protocols", async () => {
    await assert.rejects(
        validatePublicHttpUrl("file:///etc/passwd"),
        /Only HTTP and HTTPS URLs are allowed/
    );
});

test("rejects URLs containing credentials", async () => {
    await assert.rejects(
        validatePublicHttpUrl("https://user:password@example.com"),
        /URLs containing credentials are not allowed/
    );
});

test("rejects malformed URLs", async () => {
    await assert.rejects(
        validatePublicHttpUrl("not-a-valid-url"),
        /Invalid URL/
    );
});
