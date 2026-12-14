
import "dotenv/config";
import app from "./app.js";
import { connectDatabase } from "./config/database.js";

const PORT = process.env.PORT || 3003;

async function startServer() {
    try {
        await connectDatabase();

        app.listen(PORT, () => {
            console.log(`Evidence rodando na porta ${PORT}`);
        });
    } catch (error) {
        console.error("Não foi possível iniciar o Evidence:", error);
        process.exit(1);
    }
}

startServer();
