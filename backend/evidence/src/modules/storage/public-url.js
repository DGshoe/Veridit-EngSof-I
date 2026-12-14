// Signed URLs point at the storage endpoint the API uses (e.g. http://127.0.0.1:9000),
// which a remote browser cannot reach (tunnel such as ngrok). STORAGE_PUBLIC_URL swaps
// that origin for a public prefix (e.g. "/storage", served by the front's proxy back to
// the same endpoint). Path and query (the signature) stay untouched, and the proxy keeps
// the signed Host, so the signature remains valid.

export function toPublicUrl(signedUrl, publicBase = process.env.STORAGE_PUBLIC_URL) {
    const base = (publicBase || "").trim().replace(/\/+$/, "");

    if (!base) return signedUrl;

    const url = new URL(signedUrl);

    return `${base}${url.pathname}${url.search}`;
}
