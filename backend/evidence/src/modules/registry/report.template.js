// HTML of the record report (REQ14, mockup 08_Relatorio). The worker prints it
// to PDF with the same headless Chromium used for the capture.

import {
    FORMAT_LABELS,
    formatBytes,
    formatDateTime,
    recordCode
} from "./record.js";

const ESCAPES = { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" };

/** Every value of the page comes from the captured site or the user: always escaped. */
export function escapeHtml(value) {
    return String(value ?? "—").replace(/[&<>"']/g, (char) => ESCAPES[char]);
}

function field(label, value, mono = false) {
    return `<div class="field"><span>${escapeHtml(label)}</span><strong${mono ? ' class="mono"' : ""}>${escapeHtml(value)}</strong></div>`;
}

/**
 * @param {object} capture Capture row (title, url, type, requester*, id)
 * @param {object} environment { finalUrl, serverIp, browserVersion, viewport, startedAt, finishedAt }
 * @param {{ name: string, size: number, sha256: string }[]} files files covered by the report
 * @param {{ imageDataUri?: string, issuedAt: Date }} options
 */
export function renderReport(capture, environment, files, { imageDataUri, issuedAt }) {
    const code = recordCode(capture.id);
    const mainFile = files[0];

    const fileRows = files.map((file) => `
        <tr>
            <td>${escapeHtml(file.name)}</td>
            <td>${escapeHtml(formatBytes(file.size))}</td>
            <td class="mono">${escapeHtml(file.sha256)}</td>
        </tr>`).join("");

    const evidence = capture.type === "VIDEO"
        ? `<p class="note">A evidência é o vídeo <strong>${escapeHtml(mainFile.name)}</strong>
             (${escapeHtml(formatBytes(mainFile.size))}), que mostra a página carregando e sendo rolada até o fim.
             O vídeo está no pacote .zip deste registro.</p>`
        : imageDataUri
            ? `<div class="thumb"><img src="${imageDataUri}" alt="Captura da página"></div>
               <p class="note">Miniatura do início da página. A imagem completa está no arquivo
               <strong>${escapeHtml(mainFile.name)}</strong> do pacote .zip.</p>`
            : `<p class="note">Imagem no arquivo <strong>${escapeHtml(mainFile.name)}</strong> do pacote .zip.</p>`;

    return `<!DOCTYPE html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<title>Relatório do registro ${escapeHtml(code)}</title>
<style>
    @page { size: A4; margin: 18mm 16mm; }
    * { box-sizing: border-box; }
    body { font-family: "Segoe UI", Arial, sans-serif; color: #111; font-size: 11pt; margin: 0; }
    .brand { font-family: Georgia, serif; letter-spacing: 0.2em; font-size: 14pt; }
    h1 { font-family: Georgia, serif; font-weight: normal; font-size: 22pt; margin: 4px 0 6px; }
    .code { font-size: 8.5pt; font-weight: 700; letter-spacing: 0.12em; text-transform: uppercase; }
    header { border-bottom: 2px solid #111; padding-bottom: 12px; margin-bottom: 8px; }
    section { border-bottom: 1px solid #ddd; padding: 12px 0; page-break-inside: avoid; }
    h2 { font-size: 9pt; letter-spacing: 0.12em; text-transform: uppercase; margin: 0 0 8px; }
    .grid { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 24px; }
    .grid.three { grid-template-columns: 1fr 1fr 1fr; }
    .field span { display: block; font-size: 9pt; color: #555; }
    .field strong { font-size: 10pt; word-break: break-all; }
    .mono { font-family: Consolas, "Courier New", monospace; font-size: 8pt; word-break: break-all; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 5px 4px; border-bottom: 1px solid #eee; font-size: 9.5pt; vertical-align: top; }
    td:first-child { font-weight: 700; white-space: nowrap; }
    td:nth-child(2) { white-space: nowrap; color: #555; }
    .thumb { border: 1px solid #111; max-height: 105mm; overflow: hidden; }
    .thumb img { width: 100%; display: block; }
    .note { font-size: 9.5pt; color: #333; }
    .declaration { font-family: Georgia, serif; font-size: 11pt; line-height: 1.5; margin: 0; }
    footer { margin-top: 14px; border-top: 2px solid #111; padding-top: 6px; font-size: 8.5pt; color: #555; }
</style>
</head>
<body>
<header>
    <div class="brand">VERIDIT</div>
    <h1>Relatório de registro de conteúdo digital</h1>
    <div class="code">Registro Nº ${escapeHtml(code)} · Código de verificação ${escapeHtml(capture.sha256 ? capture.sha256.slice(0, 12) : mainFile.sha256.slice(0, 12))}</div>
</header>

<section>
    <h2>1. Solicitante</h2>
    <div class="grid">
        ${field("Nome", capture.requesterName)}
        ${field("OAB", capture.requesterOab || "—")}
        ${field("E-mail", capture.requesterEmail)}
        ${field("Título do registro", capture.title)}
    </div>
</section>

<section>
    <h2>2. Objeto da coleta</h2>
    <div class="grid">
        ${field("Endereço solicitado (URL)", capture.url, true)}
        ${field("Endereço final (após redirecionamentos)", environment.finalUrl, true)}
        ${field("Formato", FORMAT_LABELS[capture.type] || capture.type)}
        ${field("Período da coleta (horário de Brasília)", `${formatDateTime(environment.startedAt)} a ${formatDateTime(environment.finishedAt)}`)}
    </div>
</section>

<section>
    <h2>3. Ambiente de coleta</h2>
    <div class="grid three">
        ${field("IP do servidor do site", environment.serverIp || "—")}
        ${field("Navegador", environment.browserVersion)}
        ${field("Resolução", `${environment.viewport.width} × ${environment.viewport.height}`)}
    </div>
</section>

<section>
    <h2>4. Arquivos e hash SHA-256</h2>
    <table>${fileRows}</table>
</section>

<section>
    <h2>5. ${capture.type === "VIDEO" ? "Vídeo registrado" : "Imagem registrada"}</h2>
    ${evidence}
</section>

<section>
    <h2>6. Declaração</h2>
    <p class="declaration">A coleta foi feita de forma automatizada, a partir dos servidores do Veridit, sem
    intervenção do solicitante no conteúdo. O hash SHA-256 de cada arquivo permite verificar que ele não foi
    alterado depois da coleta (arquivo SHA256SUMS.txt do pacote .zip).</p>
</section>

<footer>Emitido em ${escapeHtml(formatDateTime(issuedAt))} (horário de Brasília) · Registro Nº ${escapeHtml(code)} · ID ${escapeHtml(capture.id)}</footer>
</body>
</html>`;
}
