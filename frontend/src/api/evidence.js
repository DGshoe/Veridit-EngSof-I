
import { authRequest } from "./client";

const EVIDENCE_URL = (
    import.meta.env.VITE_EVIDENCE_API_URL ||
    "http://localhost:3003/api"
).replace(/\/$/, "");

const evidence = {
    base: EVIDENCE_URL
};

export async function createCapture(payload) {
    return authRequest("POST", "/captures", payload, evidence);
}

export async function listCaptures(params = {}) {
    const query = new URLSearchParams(params).toString();

    const response = await authRequest(
        "GET",
        `/captures${query ? `?${query}` : ""}`,
        undefined,
        evidence
    );

    return {
        captures: response.data || [],
        pagination: response.pagination
    };
}

export async function getCapture(id) {
    const response = await authRequest(
        "GET",
        `/captures/${encodeURIComponent(id)}`,
        undefined,
        evidence
    );

    return response.data;
}

export async function getCaptureDownload(id) {
    const response = await authRequest(
        "GET",
        `/captures/${encodeURIComponent(id)}/download`,
        undefined,
        evidence
    );

    return response.data;
}
