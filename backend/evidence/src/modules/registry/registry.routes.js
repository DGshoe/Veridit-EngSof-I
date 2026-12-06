import { Router } from "express";
import authMiddleware from "../../middlewares/auth.middleware.js";

import {
    getCaptures,
    getCapture,
    downloadCapture
} from "./registry.controller.js";

const router = Router();

router.get("/captures", authMiddleware, getCaptures);
router.get("/captures/:id", authMiddleware, getCapture);
router.get("/captures/:id/download", authMiddleware, downloadCapture);

export default router;
