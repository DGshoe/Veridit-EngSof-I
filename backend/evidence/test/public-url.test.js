import { test } from "node:test";
import assert from "node:assert/strict";

import { toPublicUrl } from "../src/modules/storage/public-url.js";

const signed = "http://127.0.0.1:9000/evidence/captures/abc/registro.zip?X-Amz-Signature=xyz&X-Amz-Expires=300";

test("keeps the signed URL when no public base is configured", () => {
    assert.equal(toPublicUrl(signed, ""), signed);
    assert.equal(toPublicUrl(signed, undefined), signed);
});

test("swaps only the origin, keeping path and signature", () => {
    assert.equal(
        toPublicUrl(signed, "/storage"),
        "/storage/evidence/captures/abc/registro.zip?X-Amz-Signature=xyz&X-Amz-Expires=300"
    );
});

test("accepts an absolute public base with a trailing slash", () => {
    assert.equal(
        toPublicUrl(signed, "https://files.example.test/"),
        "https://files.example.test/evidence/captures/abc/registro.zip?X-Amz-Signature=xyz&X-Amz-Expires=300"
    );
});
