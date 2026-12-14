
import test from "node:test";
import assert from "node:assert/strict";
import {
    buildMetadata,
    checksumsFile,
    formatBytes,
    recordCode,
    sha256
} from "../src/modules/registry/record.js";
import { escapeHtml, renderReport } from "../src/modules/registry/report.template.js";

const capture = {
    id: "3e03a1be-a9cf-431d-a411-ec5b497086f3",
    title: "Página <institucional>",
    url: "https://example.com/?a=1&b=2",
    type: "IMAGE",
    requesterName: "Maria Souza",
    requesterEmail: "maria@exemplo.com",
    requesterOab: "123456/BA",
    sha256: null
};

const environment = {
    finalUrl: "https://example.com/",
    serverIp: "93.184.215.14",
    browserVersion: "Chromium 159.0",
    viewport: { width: 1440, height: 900 },
    startedAt: new Date("2026-12-12T17:02:11Z"),
    finishedAt: new Date("2026-12-12T17:02:17Z")
};

const files = [
    { name: "captura.png", size: 38162, sha256: "a".repeat(64) },
    { name: "pagina.html", size: 1256, sha256: "b".repeat(64) },
    { name: "metadados.json", size: 700, sha256: "c".repeat(64) }
];

test("record code is the first block of the id", () => {
    assert.equal(recordCode(capture.id), "3E03A1BE");
});

test("sha256 matches the known digest", () => {
    assert.equal(sha256(Buffer.from("abc")), "ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad");
});

test("bytes are formatted in pt-BR", () => {
    assert.equal(formatBytes(512), "512 B");
    assert.equal(formatBytes(38162), "37,3 KB");
    assert.equal(formatBytes(16484352), "15,7 MB");
});

test("metadata describes the collection and the requester", () => {
    const metadata = buildMetadata(capture, environment);

    assert.equal(metadata.registro, "3E03A1BE");
    assert.equal(metadata.formato, "imagem");
    assert.equal(metadata.url_final, "https://example.com/");
    assert.equal(metadata.ip_do_servidor, "93.184.215.14");
    assert.equal(metadata.resolucao, "1440x900");
    assert.equal(metadata.inicio_da_coleta, "2026-12-12T17:02:11.000Z");
    assert.deepEqual(metadata.solicitante, { nome: "Maria Souza", email: "maria@exemplo.com", oab: "123456/BA" });
});

test("checksums file follows the sha256sum format", () => {
    assert.equal(
        checksumsFile(files.slice(0, 2)),
        `${"a".repeat(64)}  captura.png\n${"b".repeat(64)}  pagina.html\n`
    );
});

test("HTML values are escaped", () => {
    assert.equal(escapeHtml(`<script>"x" & 'y'</script>`), "&lt;script&gt;&quot;x&quot; &amp; &#39;y&#39;&lt;/script&gt;");
    assert.equal(escapeHtml(null), "—");
});

test("report has requester, object, environment, hashes and declaration", () => {
    const html = renderReport(capture, environment, files, {
        imageDataUri: "data:image/png;base64,AAAA",
        issuedAt: new Date("2026-12-12T17:03:00Z")
    });

    assert.match(html, /Registro Nº 3E03A1BE/);
    assert.match(html, /Código de verificação aaaaaaaaaaaa/);
    assert.match(html, /Maria Souza/);
    assert.match(html, /123456\/BA/);
    assert.match(html, /https:\/\/example\.com\/\?a=1&amp;b=2/);
    assert.match(html, /Página &lt;institucional&gt;/);
    assert.match(html, /93\.184\.215\.14/);
    assert.match(html, /1440 × 900/);
    assert.match(html, /12\/12\/2026, 14:02:11 a 12\/12\/2026, 14:02:17/);
    for (const file of files) {
        assert.ok(html.includes(file.sha256));
    }
    assert.match(html, /data:image\/png;base64,AAAA/);
    assert.match(html, /Declaração/);
    assert.doesNotMatch(html, /<institucional>/);
});

test("video report points to the video file instead of an image", () => {
    const html = renderReport({ ...capture, type: "VIDEO" }, environment,
        [{ name: "captura.webm", size: 824860, sha256: "d".repeat(64) }],
        { issuedAt: new Date() });

    assert.match(html, /Vídeo registrado/);
    assert.match(html, /captura\.webm/);
    assert.doesNotMatch(html, /<img/);
});
