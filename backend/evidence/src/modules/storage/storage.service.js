import fs from "node:fs";
import {
    PutObjectCommand
} from "@aws-sdk/client-s3";

import {
    s3Client,
    ensureStorageBucket
} from "../../config/storage.js";

import bucket from "../../config/storage.js";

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
