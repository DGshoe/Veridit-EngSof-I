
import "dotenv/config";

import { Worker } from "bullmq";
import { chromium } from "playwright";
import fs from "node:fs/promises";
import os from "node:os";
import path from "node:path";

import Capture from "../models/Capture.js";
import sequelize from "../config/database.js";
import { uploadBuffer } from "../modules/storage/storage.service.js";
import { ensureStorageBucket } from "../config/storage.js";
import { validatePublicHttpUrl } from "../utils/url-security.js";
import { buildZip } from "../utils/zip.js";
import { refundCreditsOrLog } from "../modules/credits/credits.client.js";
import {
    CAPTURE_FORMATS,
    videoDurationMs,
    failureOutcome
} from "../modules/capture/capture.policy.js";
import {
    buildMetadata,
    checksumsFile,
    sha256
} from "../modules/registry/record.js";
import { renderReport } from "../modules/registry/report.template.js";
import {
    EVENT_TYPES,
    captureCompletedData,
    captureFailedData
} from "../modules/outbox/outbox.events.js";
import { recordEvent, relayPendingOrLog } from "../modules/outbox/outbox.relay.js";

const connection = {
    host: process.env.REDIS_HOST || "127.0.0.1",
    port: Number(process.env.REDIS_PORT || 6379)
};

const VIEWPORT = { width: 1440, height: 900 };
const SCROLL_STEP_MS = 250;
const OUTBOX_RELAY_INTERVAL_MS = 30000;

/** Every request of the page goes through the SSRF check (redirects, assets, iframes). */
async function blockNonPublicRequests(page) {
    await page.route("**/*", async (route) => {
        try {
            await validatePublicHttpUrl(route.request().url());
            await route.continue();
        } catch {
            await route.abort("blockedbyclient");
        }
    });
}

async function openPage(page, url) {
    await blockNonPublicRequests(page);

    const response = await page.goto(url, { waitUntil: "networkidle", timeout: 30000 });
    const address = response ? await response.serverAddr().catch(() => null) : null;

    return { serverIp: address?.ipAddress || null };
}

/** Full-page PNG, plus a viewport-sized thumbnail for the report. */
async function takeScreenshot(browser, url, filePath) {
    const context = await browser.newContext({ viewport: VIEWPORT });

    try {
        const page = await context.newPage();
        const { serverIp } = await openPage(page, url);

        const thumbnail = await page.screenshot({ type: "png" });
        await page.screenshot({ path: filePath, fullPage: true, type: "png" });

        return { serverIp, thumbnail, html: await page.content(), finalUrl: page.url() };
    } finally {
        await context.close();
    }
}

/**
 * Screen recording: loads the page and scrolls it from top to bottom during
 * CAPTURE_VIDEO_SECONDS, so the whole content appears in the video.
 */
async function recordVideo(browser, url, filePath, workDirectory) {
    const context = await browser.newContext({
        viewport: VIEWPORT,
        recordVideo: { dir: workDirectory, size: VIEWPORT }
    });

    let video;
    let result;

    try {
        const page = await context.newPage();
        video = page.video();
        const { serverIp } = await openPage(page, url);

        const durationMs = videoDurationMs();
        const steps = Math.max(Math.floor(durationMs / SCROLL_STEP_MS), 1);
        const scrollable = await page.evaluate(() =>
            Math.max(document.documentElement.scrollHeight - window.innerHeight, 0)
        );
        const stepPixels = scrollable / steps;

        for (let i = 0; i < steps; i++) {
            if (stepPixels > 0) {
                await page.evaluate((y) => window.scrollTo(0, y), Math.round(stepPixels * (i + 1)));
            }
            await page.waitForTimeout(SCROLL_STEP_MS);
        }

        result = { serverIp, thumbnail: null, html: await page.content(), finalUrl: page.url() };
    } finally {
        // The video file is only complete after the context is closed.
        await context.close();
    }

    await video.saveAs(filePath);

    return result;
}

/** REQ14: the report HTML printed to PDF, without JavaScript or network access. */
async function printReport(browser, html) {
    const context = await browser.newContext({ javaScriptEnabled: false, offline: true });

    try {
        const page = await context.newPage();
        await page.setContent(html, { waitUntil: "load" });

        return await page.pdf({ format: "A4", printBackground: true, preferCSSPageSize: true });
    } finally {
        await context.close();
    }
}

/**
 * Collects the page and builds the whole record: main file, page HTML,
 * metadata, SHA-256 of each file, PDF report and .zip package (REQ08–15).
 */
async function buildRecord(browser, capture, workDirectory) {
    const format = CAPTURE_FORMATS[capture.type];

    if (!format) {
        throw new Error(`Unsupported capture type: ${capture.type}`);
    }

    const mainName = `captura.${format.extension}`;
    const mainPath = path.join(workDirectory, mainName);
    const startedAt = new Date();

    const collected = capture.type === "VIDEO"
        ? await recordVideo(browser, capture.url, mainPath, workDirectory)
        : await takeScreenshot(browser, capture.url, mainPath);

    const environment = {
        finalUrl: collected.finalUrl,
        serverIp: collected.serverIp,
        browserVersion: `Chromium ${browser.version()}`,
        viewport: VIEWPORT,
        startedAt,
        finishedAt: new Date()
    };

    const prefix = `captures/${capture.id}`;
    const contents = [
        { name: mainName, mimeType: format.mimeType, body: await fs.readFile(mainPath) },
        { name: "pagina.html", mimeType: "text/html; charset=utf-8", body: Buffer.from(collected.html, "utf8") },
        {
            name: "metadados.json",
            mimeType: "application/json",
            body: Buffer.from(JSON.stringify(buildMetadata(capture, environment), null, 2), "utf8")
        }
    ];

    const describe = (item) => ({
        name: item.name,
        objectKey: `${prefix}/${item.name}`,
        mimeType: item.mimeType,
        size: item.body.length,
        sha256: sha256(item.body)
    });

    const files = contents.map(describe);

    const reportHtml = renderReport(capture, environment, files, {
        imageDataUri: collected.thumbnail ? `data:image/png;base64,${collected.thumbnail.toString("base64")}` : null,
        issuedAt: new Date()
    });
    const report = { name: "relatorio.pdf", mimeType: "application/pdf", body: await printReport(browser, reportHtml) };
    contents.push(report);
    files.push(describe(report));

    const zip = buildZip([
        ...contents.map((item) => ({ name: item.name, data: item.body })),
        { name: "SHA256SUMS.txt", data: Buffer.from(checksumsFile(files), "utf8") }
    ]);
    const packageKey = `${prefix}/registro.zip`;

    for (const item of contents) {
        await uploadBuffer({ body: item.body, objectKey: `${prefix}/${item.name}`, mimeType: item.mimeType });
    }
    await uploadBuffer({ body: zip, objectKey: packageKey, mimeType: "application/zip" });

    return { environment, files, packageKey };
}

async function processCapture(job) {
    const { captureId } = job.data;
    const capture = await Capture.findByPk(captureId);

    if (!capture) {
        throw new Error("Capture not found.");
    }

    if (capture.status === "COMPLETED") {
        return { captureId, status: "COMPLETED" };
    }

    await capture.update({
        status: "PROCESSING",
        startedAt: new Date(),
        finishedAt: null
    });

    let browser;
    let temporaryDirectory;

    try {
        temporaryDirectory = await fs.mkdtemp(
            path.join(os.tmpdir(), "evidence-capture-")
        );

        browser = await chromium.launch({ headless: true });

        const { environment, files, packageKey } = await buildRecord(browser, capture, temporaryDirectory);
        const [main, , , report] = files;

        // Status and event in the same transaction (outbox, ADR-011).
        await sequelize.transaction(async (transaction) => {
            await capture.update({
                status: "COMPLETED",
                objectKey: main.objectKey,
                fileName: main.name,
                mimeType: main.mimeType,
                fileSize: main.size,
                sha256: main.sha256,
                files,
                reportObjectKey: report.objectKey,
                packageObjectKey: packageKey,
                finalUrl: environment.finalUrl,
                serverIp: environment.serverIp,
                browserVersion: environment.browserVersion,
                finishedAt: environment.finishedAt
            }, { transaction });

            await recordEvent(EVENT_TYPES.CAPTURE_COMPLETED, captureCompletedData(capture), transaction);
        });

        await relayPendingOrLog();

        return { captureId, objectKey: main.objectKey };

    } catch (error) {
        const outcome = failureOutcome(job);

        if (!outcome.finished) {
            await capture.update({ status: outcome.status, finishedAt: null });
            throw error;
        }

        // No more retries: the user gets the credits back (idempotent on Commerce)
        // and an e-mail saying the capture failed.
        const refunded = outcome.refund ? await refundCreditsOrLog(capture) : false;

        await sequelize.transaction(async (transaction) => {
            await capture.update({ status: "FAILED", finishedAt: new Date() }, { transaction });
            await recordEvent(EVENT_TYPES.CAPTURE_FAILED, captureFailedData(capture, refunded), transaction);
        });

        await relayPendingOrLog();

        throw error;

    } finally {
        if (browser) {
            await browser.close();
        }

        if (temporaryDirectory) {
            await fs.rm(temporaryDirectory, {
                recursive: true,
                force: true
            });
        }
    }
}

const worker = new Worker(
    "capture-queue",
    processCapture,
    {
        connection,
        concurrency: 2
    }
);

worker.on("completed", (job) => {
    console.log(`Capture completed: ${job.data.captureId}`);
});

worker.on("failed", (job, error) => {
    console.error(
        `Capture failed: ${job?.data?.captureId}`,
        error.message
    );
});

await sequelize.authenticate();
await ensureStorageBucket();

// Events that could not be published right away (Notification down) are retried here.
setInterval(relayPendingOrLog, OUTBOX_RELAY_INTERVAL_MS);
await relayPendingOrLog();

console.log("Capture Worker started.");

worker.on("error", (error) => {
    console.error("Capture Worker error:", error);
});
