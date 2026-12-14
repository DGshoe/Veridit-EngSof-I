import { Router } from "express";
import authMiddleware from "../../middlewares/auth.middleware.js";

import {
    getCaptures,
    getCapture,
    downloadCapture,
    downloadReport,
    downloadPackage,
    updateCaptureScope
} from "./registry.controller.js";

const router = Router();

router.get("/captures", authMiddleware, getCaptures);
router.get("/captures/:id", authMiddleware, getCapture);
router.get("/captures/:id/download", authMiddleware, downloadCapture);
// REQ14: PDF report · REQ15: .zip package (files + report + SHA256SUMS.txt)
router.get("/captures/:id/report", authMiddleware, downloadReport);
router.get("/captures/:id/package", authMiddleware, downloadPackage);
// ADR-014: share with an organization / make personal again
router.patch("/captures/:id/scope", authMiddleware, updateCaptureScope);

export default router;
