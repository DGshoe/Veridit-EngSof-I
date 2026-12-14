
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

/** ADR-014 — share with an organization (its id) or make personal again (null). */
export async function updateCaptureScope(id, organizationId) {
    const response = await authRequest(
        "PATCH",
        `/captures/${encodeURIComponent(id)}/scope`,
        { organization_id: organizationId },
        evidence
    );

    return response.data;
}

/** params.organization_id: records shared with that organization; without it, the user's own records. */
export async function listCaptures(params = {}) {
    const clean = Object.fromEntries(Object.entries(params).filter(([, value]) => value));
    const query = new URLSearchParams(clean).toString();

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

/** artifact: "download" (main file), "report" (PDF, REQ14) or "package" (.zip, REQ15) → { downloadUrl, fileName, ... } */
async function getArtifact(id, artifact) {
    const response = await authRequest(
        "GET",
        `/captures/${encodeURIComponent(id)}/${artifact}`,
        undefined,
        evidence
    );

    return response.data;
}

export const getCaptureDownload = (id) => getArtifact(id, "download");
export const getCaptureReport = (id) => getArtifact(id, "report");
export const getCapturePackage = (id) => getArtifact(id, "package");
