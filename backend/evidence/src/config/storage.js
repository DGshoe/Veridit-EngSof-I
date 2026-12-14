import {
    S3Client,
    HeadBucketCommand,
    CreateBucketCommand
} from "@aws-sdk/client-s3";

const bucket = process.env.STORAGE_BUCKET || "evidence";

export const s3Client = new S3Client({
    endpoint: process.env.STORAGE_ENDPOINT || "http://127.0.0.1:9000",
    region: process.env.STORAGE_REGION || "us-east-1",
    forcePathStyle: process.env.STORAGE_FORCE_PATH_STYLE !== "false",
    credentials: {
        accessKeyId: process.env.STORAGE_ACCESS_KEY,
        secretAccessKey: process.env.STORAGE_SECRET_KEY
    }
});

export async function ensureStorageBucket() {
    try {
        await s3Client.send(
            new HeadBucketCommand({ Bucket: bucket })
        );
    } catch (error) {
        const bucketNotFound =
            error.name === "NotFound" ||
            error.name === "NoSuchBucket" ||
            error.$metadata?.httpStatusCode === 404;

        if (!bucketNotFound) {
            throw error;
        }

        try {
            await s3Client.send(
                new CreateBucketCommand({ Bucket: bucket })
            );
        } catch (createError) {
            if (createError.name !== "BucketAlreadyOwnedByYou") {
                throw createError;
            }
        }
    }
}

export default bucket;
