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


export async function createDownloadUrl(objectKey) {
    const command = new GetObjectCommand({
        Bucket: bucket,
        Key: objectKey
    });

    return getSignedUrl(s3Client, command, {
        expiresIn: 300
    });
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
