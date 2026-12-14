import fs from "node:fs";
import {
    PutObjectCommand,
    GetObjectCommand
} from "@aws-sdk/client-s3";

import {
    s3Client,
    ensureStorageBucket
} from "../../config/storage.js";

import bucket from "../../config/storage.js";

import { getSignedUrl } from "@aws-sdk/s3-request-presigner";
import { toPublicUrl } from "./public-url.js";

export const DOWNLOAD_URL_TTL_SECONDS = 300;

/**
 * Short-lived signed URL (ADR-008). With downloadName the browser saves the file
 * with that name instead of opening it.
 */
export async function createDownloadUrl(objectKey, downloadName) {
    const command = new GetObjectCommand({
        Bucket: bucket,
        Key: objectKey,
        ...(downloadName
            ? { ResponseContentDisposition: `attachment; filename="${downloadName.replace(/"/g, "")}"` }
            : {})
    });

    const signedUrl = await getSignedUrl(s3Client, command, {
        expiresIn: DOWNLOAD_URL_TTL_SECONDS
    });

    return toPublicUrl(signedUrl);
}

export async function uploadCapture({
    filePath,
    objectKey,
    mimeType,
    fileSize
}) {
    await ensureStorageBucket();

    await s3Client.send(
        new PutObjectCommand({
            Bucket: bucket,
            Key: objectKey,
            Body: fs.createReadStream(filePath),
            ContentType: mimeType,
            ContentLength: fileSize
        })
    );

    return objectKey;
}

export async function uploadBuffer({ body, objectKey, mimeType }) {
    await ensureStorageBucket();

    await s3Client.send(
        new PutObjectCommand({
            Bucket: bucket,
            Key: objectKey,
            Body: body,
            ContentType: mimeType,
            ContentLength: body.length
        })
    );

    return objectKey;
}
