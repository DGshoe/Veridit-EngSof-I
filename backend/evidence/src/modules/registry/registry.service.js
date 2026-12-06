
import { Op } from "sequelize";
import Capture from "../../models/Capture.js";

export async function listCaptures(userId, filters = {}) {
    const where = { userId };

    if (filters.status) {
        where.status = filters.status;
    }

    if (filters.type) {
        where.type = filters.type;
    }

    const page = Math.max(Number(filters.page) || 1, 1);
    const limit = Math.min(
        Math.max(Number(filters.limit) || 10, 1),
        100
    );

    const { count, rows } = await Capture.findAndCountAll({
        where,
        order: [["createdAt", "DESC"]],
        limit,
        offset: (page - 1) * limit
    });

    return {
        captures: rows,
        pagination: {
            total: count,
            page,
            limit,
            totalPages: Math.ceil(count / limit)
        }
    };
}

export async function getCaptureById(captureId, userId) {
    const capture = await Capture.findOne({
        where: {
            id: captureId,
            userId
        }
    });

    return capture;
}
