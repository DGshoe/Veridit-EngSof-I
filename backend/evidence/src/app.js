import express from "express";
import cors from "cors";

import captureRoutes from "./modules/capture/capture.routes.js";
// import registryRoutes from "./modules/registry/registry.routes.js";
// import reportRoutes from "./modules/report/report.routes.js";

const app = express();

app.use(cors());
app.use(express.json());

app.get("/health", (req, res) => {
    res.json({
        service: "Evidence",
        status: "online"
    });
});

app.use("/api/", captureRoutes);
// app.use("/api/v1", registryRoutes);
// app.use("/api/v1", reportRoutes);

export default app;
