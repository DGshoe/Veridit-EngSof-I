
import "dotenv/config";

import { Worker } from "bullmq";
import { chromium } from "playwright";
import fs from "node:fs/promises";
import path from "node:path";

import Capture from "../models/Capture.js";
import sequelize from "../config/database.js";

const connection = {
    host: process.env.REDIS_HOST || "localhost",
    port: Number(process.env.REDIS_PORT || 6379)
};

const storageDirectory = path.resolve("storage/captures");

async function processCapture(job) {
    const { captureId } = job.data;

    const capture = await Capture.findByPk(captureId);

    if (!capture) {
        throw new Error("Captura não encontrada.");
    }

    if (capture.status === "COMPLETED") {
        return;
    }

    await capture.update({
        status: "PROCESSING"
    });

    let browser;

    try {
        if (capture.type !== "IMAGE") {
            throw new Error("Tipo de captura ainda não implementado.");
        }

        await fs.mkdir(storageDirectory, { recursive: true });

        browser = await chromium.launch({
            headless: true
        });

        const page = await browser.newPage({
            viewport: {
                width: 1440,
                height: 900
            }
        });

        await page.goto(capture.url, {
            waitUntil: "networkidle",
            timeout: 30000
        });

        const fileName = `${capture.id}.png`;
        const filePath = path.join(storageDirectory, fileName);

        await page.screenshot({
            path: filePath,
            fullPage: true,
            type: "png"
        });

        const stats = await fs.stat(filePath);

        await capture.update({
            status: "COMPLETED",
            objectKey: `captures/${fileName}`,
            fileName,
            mimeType: "image/png",
            fileSize: stats.size,
            finishedAt: new Date()
        });

        return { captureId, fileName };

    } catch (error) {
        await capture.update({
            status: "FAILED",
            finishedAt: new Date()
        });

        throw error;

    } finally {
        if (browser) {
            await browser.close();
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
    console.log(`Captura concluída: ${job.data.captureId}`);
});

worker.on("failed", (job, error) => {
    console.error(
        `Falha na captura ${job?.data?.captureId}:`,
        error.message
    );
});

await sequelize.authenticate();

console.log("Capture Worker iniciado.");
