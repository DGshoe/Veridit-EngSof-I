import jwt from "jsonwebtoken";

export default function authMiddleware(req, res, next) {
    const authorization = req.headers.authorization;

    if (!authorization) {
        return res.status(401).json({
            message: "Token não informado."
        });
    }

    const token = authorization.split(" ")[1];

    try {
        const publicKey = process.env.JWT_PUBLIC_KEY.replace(
            /\\n/g,
            "\n"
        );

        const decoded = jwt.verify(token, publicKey, {
            algorithms: ["RS256"]
        });

        req.user = {
            id: decoded.sub
        };

        next();

    } catch (error) {
        return res.status(401).json({
            message: "Token inválido ou expirado."
        });
    }
}
