
"use strict";

module.exports = {
    async up(queryInterface, Sequelize) {
        await queryInterface.createTable("captures", {
            id: {
                type: Sequelize.UUID,
                defaultValue: Sequelize.UUIDV4,
                primaryKey: true,
                allowNull: false
            },
            user_id: {
                type: Sequelize.UUID,
                allowNull: false
            },
            title: {
                type: Sequelize.STRING,
                allowNull: false
            },
            url: {
                type: Sequelize.TEXT,
                allowNull: false
            },
            type: {
                type: Sequelize.ENUM("IMAGE", "VIDEO"),
                allowNull: false
            },
            status: {
                type: Sequelize.ENUM(
                    "PENDING",
                    "PROCESSING",
                    "COMPLETED",
                    "FAILED"
                ),
                allowNull: false,
                defaultValue: "PENDING"
            },
            object_key: {
                type: Sequelize.STRING,
                allowNull: true
            },
            file_name: {
                type: Sequelize.STRING,
                allowNull: true
            },
            mime_type: {
                type: Sequelize.STRING,
                allowNull: true
            },
            file_size: {
                type: Sequelize.BIGINT,
                allowNull: true
            },
            started_at: {
                type: Sequelize.DATE,
                allowNull: false,
                defaultValue: Sequelize.literal("CURRENT_TIMESTAMP")
            },
            finished_at: {
                type: Sequelize.DATE,
                allowNull: true
            },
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

        await queryInterface.addIndex("captures", [
            "user_id",
            "created_at"
        ]);

        await queryInterface.addIndex("captures", ["status"]);
    },

    async down(queryInterface) {
        await queryInterface.dropTable("captures");
        await queryInterface.sequelize.query(
            'DROP TYPE IF EXISTS "enum_captures_type";'
        );
        await queryInterface.sequelize.query(
            'DROP TYPE IF EXISTS "enum_captures_status";'
        );
    }
};
