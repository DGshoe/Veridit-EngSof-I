
import { lookup } from "node:dns/promises";
import { isIP } from "node:net";
import ipaddr from "ipaddr.js";

function isPublicIp(address) {
    if (!ipaddr.isValid(address)) {
        return false;
    }

    const parsedAddress = ipaddr.process(address);

    return parsedAddress.range() === "unicast";
}

async function validatePublicHost(hostname) {
    const host = hostname.toLowerCase().replace(/\.$/, "");

    if (
        !host ||
        host === "localhost" ||
        host.endsWith(".localhost") ||
        host.endsWith(".local") ||
        host.endsWith(".internal")
    ) {
        throw new Error("Local and internal hosts are not allowed.");
    }

    if (isIP(host)) {
        if (!isPublicIp(host)) {
            throw new Error("Private or reserved IP addresses are not allowed.");
        }

        return;
    }

    let addresses;

    try {
        addresses = await lookup(host, {
            all: true,
            verbatim: true
        });
    } catch {
        throw new Error("Unable to resolve the requested host.");
    }

    if (
        addresses.length === 0 ||
        addresses.some(({ address }) => !isPublicIp(address))
    ) {
        throw new Error("The host resolves to a private or reserved IP address.");
    }
}

export async function validatePublicHttpUrl(value) {
    let url;

    try {
        url = new URL(value);
    } catch {
        throw new Error("Invalid URL.");
    }

    if (!["http:", "https:"].includes(url.protocol)) {
        throw new Error("Only HTTP and HTTPS URLs are allowed.");
    }

    if (url.username || url.password) {
        throw new Error("URLs containing credentials are not allowed.");
    }

    await validatePublicHost(url.hostname);

    return url;
}
