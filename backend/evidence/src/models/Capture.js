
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
        },

        // Requester, from Identity's /me when the capture is created (report, e-mail).
        requesterName: { type: DataTypes.STRING(150), allowNull: true, field: "requester_name" },
        requesterEmail: { type: DataTypes.STRING(150), allowNull: true, field: "requester_email" },
        requesterOab: { type: DataTypes.STRING(30), allowNull: true, field: "requester_oab" },

        // Collection environment
        finalUrl: { type: DataTypes.TEXT, allowNull: true, field: "final_url" },
        serverIp: { type: DataTypes.STRING(64), allowNull: true, field: "server_ip" },
        browserVersion: { type: DataTypes.STRING(100), allowNull: true, field: "browser_version" },

        // SHA-256 of the main file, and every file of the record:
        // [{ name, objectKey, mimeType, size, sha256 }]
        sha256: { type: DataTypes.STRING(64), allowNull: true },
        files: { type: DataTypes.JSONB, allowNull: true },

        // ADR-014: null = personal record; otherwise shared with this organization.
        organizationId: { type: DataTypes.UUID, allowNull: true, field: "organization_id" },
        organizationName: { type: DataTypes.STRING(150), allowNull: true, field: "organization_name" },

        reportObjectKey: { type: DataTypes.STRING, allowNull: true, field: "report_object_key" },
        packageObjectKey: { type: DataTypes.STRING, allowNull: true, field: "package_object_key" }
    },
    {
        tableName: "captures",
        timestamps: true,
        underscored: true
    }
);

export default Capture;
