
import "dotenv/config";

import { Worker } from "bullmq";
import { chromium } from "playwright";
import fs from "node:fs/promises";
import os from "node:os";
import path from "node:path";

import Capture from "../models/Capture.js";
import sequelize from "../config/database.js";
import { uploadCapture } from "../modules/storage/storage.service.js";
import { ensureStorageBucket } from "../config/storage.js";
import { validatePublicHttpUrl } from "../utils/url-security.js";

const connection = {
    host: process.env.REDIS_HOST || "127.0.0.1",
    port: Number(process.env.REDIS_PORT || 6379)
};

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
        if (capture.type !== "IMAGE") {
            throw new Error("Capture type is not implemented.");
        }

        temporaryDirectory = await fs.mkdtemp(
            path.join(os.tmpdir(), "evidence-capture-")
        );

        browser = await chromium.launch({
            headless: true
        });

        const page = await browser.newPage({
            viewport: {
                width: 1440,
                height: 900
            }
        });

        await page.route("**/*", async (route) => {
            try {
                await validatePublicHttpUrl(route.request().url());
                await route.continue();
            } catch {
                await route.abort("blockedbyclient");
            }
        });

        await page.goto(capture.url, {
            waitUntil: "networkidle",
            timeout: 30000
        });

        const fileName = `${capture.id}.png`;
        const filePath = path.join(temporaryDirectory, fileName);
        const objectKey = `captures/${capture.id}/${fileName}`;

        await page.screenshot({
            path: filePath,
            fullPage: true,
            type: "png"
        });

        const stats = await fs.stat(filePath);

        await uploadCapture({
            filePath,
            objectKey,
            mimeType: "image/png",
            fileSize: stats.size
        });

        await capture.update({
            status: "COMPLETED",
            objectKey,
            fileName,
            mimeType: "image/png",
            fileSize: stats.size,
            finishedAt: new Date()
        });

        return { captureId, objectKey };

    } catch (error) {
        const maxAttempts = Number(job.opts.attempts || 1);
        const isLastAttempt = job.attemptsMade + 1 >= maxAttempts;

        await capture.update({
            status: isLastAttempt ? "FAILED" : "PENDING",
            finishedAt: isLastAttempt ? new Date() : null
        });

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

console.log("Capture Worker started.");

worker.on("error", (error) => {
    console.error("Capture Worker error:", error);
});
