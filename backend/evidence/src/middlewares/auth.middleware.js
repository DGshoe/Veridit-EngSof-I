
import jwt from "jsonwebtoken";

function loadPublicKey() {
    const configuredKey = process.env.JWT_PUBLIC_KEY?.trim();

    if (!configuredKey) {
        throw new Error("JWT_PUBLIC_KEY is not configured.");
    }

    let publicKey;

    if (configuredKey.startsWith("base64:")) {
        publicKey = Buffer.from(
            configuredKey.slice(7),
            "base64"
        ).toString("utf8");
    } else {
        publicKey = configuredKey.replace(/\\n/g, "\n");
    }

    if (
        !publicKey.includes("-----BEGIN PUBLIC KEY-----") ||
        !publicKey.includes("-----END PUBLIC KEY-----")
    ) {
        throw new Error("JWT_PUBLIC_KEY is not a valid PEM public key.");
    }

    return publicKey;
}

export default function authMiddleware(req, res, next) {
    const authorization = req.headers.authorization;
    const match = authorization?.match(/^Bearer\s+(.+)$/i);

    if (!match) {
        return res.status(401).json({
            message: "Token não informado ou formato inválido."
        });
    }

    let publicKey;

    try {
        publicKey = loadPublicKey();
    } catch (error) {
        console.error("JWT configuration error:", error.message);

        return res.status(500).json({
            message: "Erro na configuração de autenticação."
        });
    }

    try {
        const decoded = jwt.verify(match[1], publicKey, {
            algorithms: ["RS256"]
        });

        if (!decoded.sub) {
            return res.status(401).json({
                message: "Token não contém identificação do usuário."
            });
        }

        req.user = {
            id: decoded.sub,
            // Forwarded to Identity's /me to read the requester (report, e-mails).
            token: match[1]
        };

        return next();
    } catch (error) {
        console.error("JWT validation failed:", {
            name: error.name,
            message: error.message
        });

        return res.status(401).json({
            message: "Token inválido ou expirado."
        });
    }
}
