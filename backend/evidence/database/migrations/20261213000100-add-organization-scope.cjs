"use strict";

// ADR-014: a record is personal (organization_id null) or shared with an
// organization. user_id stays the creator (audit trail). organization_name is a
// snapshot for display; membership is always checked live in Identity.
module.exports = {
    async up(queryInterface, Sequelize) {
        await queryInterface.addColumn("captures", "organization_id", {
            type: Sequelize.UUID,
            allowNull: true
        });

        await queryInterface.addColumn("captures", "organization_name", {
            type: Sequelize.STRING(150),
            allowNull: true
        });

        await queryInterface.addIndex("captures", ["organization_id", "created_at"]);
    },

    async down(queryInterface) {
        await queryInterface.removeIndex("captures", ["organization_id", "created_at"]);
        await queryInterface.removeColumn("captures", "organization_name");
        await queryInterface.removeColumn("captures", "organization_id");
    }
};
