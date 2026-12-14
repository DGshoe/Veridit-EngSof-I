"use strict";

// REQ10/11 (e-mails), REQ14 (relatório) e REQ15 (.zip): dados do solicitante,
// arquivos com hash SHA-256, relatório, pacote e o outbox de eventos (ADR-011).
module.exports = {
    async up(queryInterface, Sequelize) {
        const columns = {
            requester_name: { type: Sequelize.STRING(150), allowNull: true },
            requester_email: { type: Sequelize.STRING(150), allowNull: true },
            requester_oab: { type: Sequelize.STRING(30), allowNull: true },
            final_url: { type: Sequelize.TEXT, allowNull: true },
            server_ip: { type: Sequelize.STRING(64), allowNull: true },
            browser_version: { type: Sequelize.STRING(100), allowNull: true },
            sha256: { type: Sequelize.STRING(64), allowNull: true },
            files: { type: Sequelize.JSONB, allowNull: true },
            report_object_key: { type: Sequelize.STRING, allowNull: true },
            package_object_key: { type: Sequelize.STRING, allowNull: true }
        };

        for (const [name, definition] of Object.entries(columns)) {
            await queryInterface.addColumn("captures", name, definition);
        }

        await queryInterface.createTable("outbox_messages", {
            id: {
                type: Sequelize.UUID,
                defaultValue: Sequelize.UUIDV4,
                primaryKey: true,
                allowNull: false
            },
            type: { type: Sequelize.STRING(100), allowNull: false },
            payload: { type: Sequelize.JSONB, allowNull: false },
            occurred_at: { type: Sequelize.DATE, allowNull: false },
            published_at: { type: Sequelize.DATE, allowNull: true },
            attempts: { type: Sequelize.INTEGER, allowNull: false, defaultValue: 0 },
            last_error: { type: Sequelize.STRING(255), allowNull: true },
            created_at: {
                type: Sequelize.DATE,
                allowNull: false,
                defaultValue: Sequelize.literal("CURRENT_TIMESTAMP")
            },
            updated_at: {
                type: Sequelize.DATE,
                allowNull: false,
                defaultValue: Sequelize.literal("CURRENT_TIMESTAMP")
            }
        });

        await queryInterface.addIndex("outbox_messages", ["published_at", "occurred_at"]);
    },

    async down(queryInterface) {
        await queryInterface.dropTable("outbox_messages");

        for (const name of [
            "requester_name", "requester_email", "requester_oab", "final_url", "server_ip",
            "browser_version", "sha256", "files", "report_object_key", "package_object_key"
        ]) {
            await queryInterface.removeColumn("captures", name);
        }
    }
};
