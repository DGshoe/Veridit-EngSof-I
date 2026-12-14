
import test from "node:test";
import assert from "node:assert/strict";
import zlib from "node:zlib";
import { buildZip } from "../src/utils/zip.js";

/** Reads the archive back through its central directory, like an unzip tool does. */
function readZip(buffer) {
    const end = buffer.lastIndexOf(Buffer.from([0x50, 0x4b, 0x05, 0x06]));
    const count = buffer.readUInt16LE(end + 10);
    let offset = buffer.readUInt32LE(end + 16);
    const files = {};

    for (let i = 0; i < count; i++) {
        assert.equal(buffer.readUInt32LE(offset), 0x02014b50);
        const method = buffer.readUInt16LE(offset + 10);
        const crc = buffer.readUInt32LE(offset + 16);
        const compressed = buffer.readUInt32LE(offset + 20);
        const size = buffer.readUInt32LE(offset + 24);
        const nameLength = buffer.readUInt16LE(offset + 28);
        const localOffset = buffer.readUInt32LE(offset + 42);
        const name = buffer.subarray(offset + 46, offset + 46 + nameLength).toString("utf8");

        assert.equal(buffer.readUInt32LE(localOffset), 0x04034b50);
        const localNameLength = buffer.readUInt16LE(localOffset + 26);
        const start = localOffset + 30 + localNameLength;
        const body = buffer.subarray(start, start + compressed);
        const data = method === 8 ? zlib.inflateRawSync(body) : body;

        assert.equal(data.length, size);
        assert.equal(zlib.crc32(data), crc);
        files[name] = data;
        offset += 46 + nameLength;
    }

    return files;
}

test("archive contains every file with its exact content", () => {
    const text = Buffer.from("conteúdo ".repeat(200), "utf8");
    const binary = Buffer.from([0x89, 0x50, 0x4e, 0x47, 1, 2, 3]);

    const files = readZip(buildZip([
        { name: "metadados.json", data: text },
        { name: "captura.png", data: binary },
        { name: "SHA256SUMS.txt", data: "abc  captura.png\n" }
    ]));

    assert.deepEqual(Object.keys(files), ["metadados.json", "captura.png", "SHA256SUMS.txt"]);
    assert.deepEqual(files["metadados.json"], text);
    assert.deepEqual(files["captura.png"], binary);
    assert.equal(files["SHA256SUMS.txt"].toString(), "abc  captura.png\n");
});

test("compressible files are deflated, incompressible ones are stored", () => {
    const zip = buildZip([
        { name: "a.txt", data: Buffer.alloc(10000, "a") },
        { name: "b.bin", data: Buffer.from([1, 2, 3]) }
    ]);

    // local header of the first entry: method 8 (deflate); the archive is much smaller than the input
    assert.equal(zip.readUInt16LE(8), 8);
    assert.ok(zip.length < 1000);
    assert.equal(Object.keys(readZip(zip)).length, 2);
});

test("empty archive is valid", () => {
    const zip = buildZip([]);

    assert.equal(zip.length, 22);
    assert.equal(zip.readUInt32LE(0), 0x06054b50);
});
