import { Router } from "express";
import {
    createCapture
} from "./capture.controller.js";

import authMiddleware from "../../middlewares/auth.middleware.js";

const router = Router();

router.post(
    "/captures",
    // authMiddleware,
    createCapture
);

export default router;
