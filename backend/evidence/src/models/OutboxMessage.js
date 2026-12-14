
import { DataTypes } from "sequelize";
import sequelize from "../config/database.js";

/** Domain events waiting to be published to Notification (ADR-011 outbox). */
const OutboxMessage = sequelize.define(
    "OutboxMessage",
    {
        id: {
            type: DataTypes.UUID,
            defaultValue: DataTypes.UUIDV4,
            primaryKey: true
        },
        type: { type: DataTypes.STRING(100), allowNull: false },
        payload: { type: DataTypes.JSONB, allowNull: false },
        occurredAt: { type: DataTypes.DATE, allowNull: false, field: "occurred_at" },
        publishedAt: { type: DataTypes.DATE, allowNull: true, field: "published_at" },
        attempts: { type: DataTypes.INTEGER, allowNull: false, defaultValue: 0 },
        lastError: { type: DataTypes.STRING(255), allowNull: true, field: "last_error" }
    },
    {
        tableName: "outbox_messages",
        timestamps: true,
        underscored: true
    }
);

export default OutboxMessage;
