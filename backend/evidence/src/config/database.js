
import { Sequelize } from "sequelize";
import "dotenv/config";

const sequelize = new Sequelize(
    process.env.DB_NAME,
    process.env.DB_USER,
    process.env.DB_PASSWORD,
    {
        host: process.env.DB_HOST,
        port: process.env.DB_PORT || 5432,
        dialect: "postgres",
        logging: process.env.NODE_ENV === "development"
            ? console.log
            : false,
        dialectOptions: {
            application_name: "evidence-service"
        },
        pool: {
            max: 10,
            min: 0,
            acquire: 30000,
            idle: 10000
        }
    }
);

export async function connectDatabase() {
    try {
        await sequelize.authenticate();
        console.log("Evidence conectado ao PostgreSQL.");
    } catch (error) {
        console.error("Erro ao conectar ao PostgreSQL:", error);
        throw error;
    }
}

export default sequelize;
