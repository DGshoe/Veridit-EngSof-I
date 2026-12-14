
import Capture from "../../models/Capture.js";
import { createDownloadUrl, DOWNLOAD_URL_TTL_SECONDS } from "../storage/storage.service.js";
import { fetchMembership } from "../identity/identity.client.js";
import { recordCode } from "./record.js";
import {
    AccessDeniedError,
    assertScopeChange,
    canChangeScope,
    canView
} from "./access.js";

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;

export const isUuid = (value) => UUID.test(String(value));

export class InvalidRequestError extends Error {}

const LIST_ATTRIBUTES = [
    "id", "userId", "title", "url", "type", "status", "sha256",
    "organizationId", "organizationName", "requesterName", "createdAt", "finishedAt"
];

/**
 * Without organizationId: the user's own records (personal and shared ones).
 * With organizationId: the records shared with that organization, for its active members (ADR-014).
 */
export async function listCaptures(userId, filters = {}) {
    let where = { userId };

    if (filters.organizationId) {
        if (!isUuid(filters.organizationId)) {
            throw new InvalidRequestError("Organização inválida.");
        }

        const membership = await fetchMembership(filters.organizationId, userId);

        if (!membership) {
            throw new AccessDeniedError("Você não é membro ativo desta organização.");
        }

        where = { organizationId: filters.organizationId };
    }

    if (filters.status) {
        where.status = filters.status;
    }

    if (filters.type) {
        where.type = filters.type;
    }

    const page = Math.max(Number(filters.page) || 1, 1);
    const limit = Math.min(
        Math.max(Number(filters.limit) || 10, 1),
        100
    );

    const { count, rows } = await Capture.findAndCountAll({
        where,
        attributes: LIST_ATTRIBUTES,
        order: [["createdAt", "DESC"]],
        limit,
        offset: (page - 1) * limit
    });

    return {
        captures: rows.map((capture) => ({
            id: capture.id,
            code: recordCode(capture.id),
            title: capture.title,
            url: capture.url,
            type: capture.type,
            status: capture.status,
            sha256: capture.sha256,
            organization: capture.organizationId
                ? { id: capture.organizationId, name: capture.organizationName }
                : null,
            author: { name: capture.requesterName },
            isOwner: capture.userId === userId,
            createdAt: capture.createdAt,
            finishedAt: capture.finishedAt
        })),
        pagination: {
            total: count,
            page,
            limit,
            totalPages: Math.ceil(count / limit)
        }
    };
}

/**
 * The record, if the user may see it: creator, or active member of the
 * organization it is shared with (checked live in Identity). Otherwise null
 * (answered as 404, so ids of other people's records are not confirmed).
 *
 * @returns {Promise<{ capture: Capture, membership: object|null }|null>}
 */
export async function findAccessibleCapture(captureId, userId) {
    // A malformed id is simply "not found" (Postgres would reject it with an error).
    if (!isUuid(captureId)) {
        return null;
    }

    const capture = await Capture.findByPk(captureId);

    if (!capture) {
        return null;
    }

    const membership = capture.organizationId
        ? await fetchMembership(capture.organizationId, userId)
        : null;

    return canView(capture, userId, membership) ? { capture, membership } : null;
}

/** View of a record for one user: no object keys; the author's name only (no e-mail). */
export function presentCapture(capture, userId, membership = null) {
    const completed = capture.status === "COMPLETED";

    return {
        id: capture.id,
        code: recordCode(capture.id),
        title: capture.title,
        url: capture.url,
        finalUrl: capture.finalUrl,
        type: capture.type,
        status: capture.status,
        fileName: capture.fileName,
        mimeType: capture.mimeType,
        fileSize: capture.fileSize,
        sha256: capture.sha256,
        files: (capture.files || []).map(({ name, mimeType, size, sha256 }) => ({ name, mimeType, size, sha256 })),
        serverIp: capture.serverIp,
        browserVersion: capture.browserVersion,
        reportAvailable: completed && Boolean(capture.reportObjectKey),
        packageAvailable: completed && Boolean(capture.packageObjectKey),
        organization: capture.organizationId
            ? { id: capture.organizationId, name: capture.organizationName }
            : null,
        author: { name: capture.requesterName },
        isOwner: capture.userId === userId,
        canChangeScope: canChangeScope(capture, userId, membership),
        startedAt: capture.startedAt,
        finishedAt: capture.finishedAt,
        createdAt: capture.createdAt,
        updatedAt: capture.updatedAt
    };
}

export async function getCaptureForUser(captureId, userId) {
    const found = await findAccessibleCapture(captureId, userId);

    return found ? presentCapture(found.capture, userId, found.membership) : null;
}

/**
 * ADR-014 — shares a record with an organization (organizationId) or makes it
 * personal again (null). The creator stays the owner (user_id) for audit.
 *
 * @returns null (not found) | the record as presentCapture
 */
export async function changeCaptureScope(captureId, userId, organizationId) {
    if (organizationId !== null && !isUuid(organizationId)) {
        throw new InvalidRequestError("Informe o id de uma organização ou null para deixar o registro pessoal.");
    }

    const found = await findAccessibleCapture(captureId, userId);

    if (!found) {
        return null;
    }

    const { capture, membership } = found;
    const targetMembership = organizationId
        ? (organizationId === capture.organizationId && membership
            ? membership
            : await fetchMembership(organizationId, userId))
        : null;

    assertScopeChange(capture, userId, membership, organizationId, targetMembership);

    const previous = capture.organizationId;

    await capture.update({
        organizationId,
        organizationName: targetMembership?.organizationName ?? null
    });

    console.info("Capture scope changed", {
        captureId: capture.id,
        by: userId,
        from: previous,
        to: organizationId
    });

    return presentCapture(capture, userId, organizationId ? targetMembership : null);
}

// name: download name (the browser saves the file); null = opened inline (preview, PDF viewer).
const ARTIFACTS = {
    capture: (capture) => ({ key: capture.objectKey, name: null, fileName: capture.fileName, mimeType: capture.mimeType }),
    report: (capture) => ({
        key: capture.reportObjectKey,
        name: null,
        fileName: `veridit-registro-${recordCode(capture.id)}-relatorio.pdf`,
        mimeType: "application/pdf"
    }),
    package: (capture) => ({
        key: capture.packageObjectKey,
        name: `veridit-registro-${recordCode(capture.id)}.zip`,
        mimeType: "application/zip"
    })
};

/**
 * Signed URL of one artifact of a record the user may see.
 * @returns null (not found) | { unavailable: true } | download data
 */
export async function getArtifactDownload(captureId, userId, artifact = "capture") {
    const found = await findAccessibleCapture(captureId, userId);

    if (!found) {
        return null;
    }

    const { capture } = found;
    const target = ARTIFACTS[artifact](capture);

    if (capture.status !== "COMPLETED" || !target.key) {
        return { unavailable: true };
    }

    return {
        downloadUrl: await createDownloadUrl(target.key, target.name),
        expiresIn: DOWNLOAD_URL_TTL_SECONDS,
        fileName: target.name || target.fileName,
        mimeType: target.mimeType,
        fileSize: artifact === "capture" ? capture.fileSize : undefined
    };
}
