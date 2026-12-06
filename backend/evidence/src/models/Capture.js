
import { DataTypes } from "sequelize";
import sequelize from "../config/database.js";

const Capture = sequelize.define(
    "Capture",
    {
        id: {
            type: DataTypes.UUID,
            defaultValue: DataTypes.UUIDV4,
            primaryKey: true
        },

        userId: {
            type: DataTypes.UUID,
            allowNull: false,
            field: "user_id"
        },

        title: {
            type: DataTypes.STRING,
            allowNull: false
        },

        url: {
            type: DataTypes.TEXT,
            allowNull: false
        },

        type: {
            type: DataTypes.ENUM("IMAGE", "VIDEO"),
            allowNull: false
        },

        status: {
            type: DataTypes.ENUM(
                "PENDING",
                "PROCESSING",
                "COMPLETED",
                "FAILED"
            ),
            defaultValue: "PENDING",
            allowNull: false
        },

        objectKey: {
            type: DataTypes.STRING,
            allowNull: true,
            field: "object_key"
        },

        fileName: {
            type: DataTypes.STRING,
            allowNull: true,
            field: "file_name"
        },

        mimeType: {
            type: DataTypes.STRING,
            allowNull: true,
            field: "mime_type"
        },

        fileSize: {
            type: DataTypes.BIGINT,
            allowNull: true,
            field: "file_size"
        },

        startedAt: {
            type: DataTypes.DATE,
            defaultValue: DataTypes.NOW,
            field: "started_at"
        },

        finishedAt: {
            type: DataTypes.DATE,
            allowNull: true,
            field: "finished_at"
        }
    },
    {
        tableName: "captures",
        timestamps: true,
        underscored: true
    }
);

export default Capture;
