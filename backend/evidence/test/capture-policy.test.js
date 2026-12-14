
import test from "node:test";
import assert from "node:assert/strict";
import {
    CAPTURE_FORMATS,
    videoDurationMs,
    failureOutcome
} from "../src/modules/capture/capture.policy.js";

test("image is saved as PNG and video as WebM", () => {
    assert.deepEqual(CAPTURE_FORMATS.IMAGE, { extension: "png", mimeType: "image/png" });
    assert.deepEqual(CAPTURE_FORMATS.VIDEO, { extension: "webm", mimeType: "video/webm" });
});

test("video duration defaults to 10 seconds", () => {
    assert.equal(videoDurationMs({}), 10000);
    assert.equal(videoDurationMs({ CAPTURE_VIDEO_SECONDS: "abc" }), 10000);
    assert.equal(videoDurationMs({ CAPTURE_VIDEO_SECONDS: "0" }), 10000);
});

test("video duration is clamped to 3–60 seconds", () => {
    assert.equal(videoDurationMs({ CAPTURE_VIDEO_SECONDS: "15" }), 15000);
    assert.equal(videoDurationMs({ CAPTURE_VIDEO_SECONDS: "1" }), 3000);
    assert.equal(videoDurationMs({ CAPTURE_VIDEO_SECONDS: "600" }), 60000);
});

test("a failed attempt with retries left goes back to PENDING without refund", () => {
    assert.deepEqual(
        failureOutcome({ attemptsMade: 0, opts: { attempts: 3 } }),
        { status: "PENDING", finished: false, refund: false }
    );
    assert.deepEqual(
        failureOutcome({ attemptsMade: 1, opts: { attempts: 3 } }),
        { status: "PENDING", finished: false, refund: false }
    );
});

test("the last failed attempt marks FAILED and refunds the credits", () => {
    assert.deepEqual(
        failureOutcome({ attemptsMade: 2, opts: { attempts: 3 } }),
        { status: "FAILED", finished: true, refund: true }
    );
});

test("a job without retries refunds on its only failure", () => {
    assert.deepEqual(
        failureOutcome({ attemptsMade: 0, opts: {} }),
        { status: "FAILED", finished: true, refund: true }
    );
});
