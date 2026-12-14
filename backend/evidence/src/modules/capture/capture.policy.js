// Pure rules of the capture worker (no I/O), kept apart so they can be unit tested.

export const CAPTURE_FORMATS = {
    IMAGE: { extension: "png", mimeType: "image/png" },
    VIDEO: { extension: "webm", mimeType: "video/webm" }
};

export const VIDEO_SECONDS_DEFAULT = 10;
export const VIDEO_SECONDS_MIN = 3;
export const VIDEO_SECONDS_MAX = 60;

/** Length of a screen recording, from CAPTURE_VIDEO_SECONDS, clamped to 3–60 s. */
export function videoDurationMs(env = process.env) {
    const seconds = Number(env.CAPTURE_VIDEO_SECONDS);

    if (!Number.isFinite(seconds) || seconds <= 0) {
        return VIDEO_SECONDS_DEFAULT * 1000;
    }

    return Math.min(Math.max(Math.round(seconds), VIDEO_SECONDS_MIN), VIDEO_SECONDS_MAX) * 1000;
}

/**
 * What to do when an attempt fails. On the last attempt the capture is FAILED
 * and the user gets the credits back; before that it goes back to PENDING.
 */
export function failureOutcome(job) {
    const maxAttempts = Math.max(Number(job?.opts?.attempts) || 1, 1);
    const isLastAttempt = (Number(job?.attemptsMade) || 0) + 1 >= maxAttempts;

    return {
        status: isLastAttempt ? "FAILED" : "PENDING",
        finished: isLastAttempt,
        refund: isLastAttempt
    };
}
