
import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { Header } from "../share/Header";
import { Footer } from "../share/Footer";
import { PageLayout } from "../share/PageLayout";
import { getCapture } from "../api/evidence";
import "./Conclusion.css";

const statusLabels = {
    PENDING: "Aguardando processamento",
    PROCESSING: "Capturando página",
    COMPLETED: "Captura concluída",
    FAILED: "Falha no processamento"
};

export function Conclusion() {
    const [searchParams] = useSearchParams();
    const captureId = searchParams.get("id");

    const [capture, setCapture] = useState(null);
    const [error, setError] = useState("");
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        if (!captureId) {
            setError("Nenhuma captura foi informada.");
            setLoading(false);
            return;
        }

        let active = true;
        let intervalId;

        async function loadCapture() {
            try {
                const result = await getCapture(captureId);

                if (!active) return;

                setCapture(result);
                setError("");

                if (
                    result.status === "COMPLETED" ||
                    result.status === "FAILED"
                ) {
                    clearInterval(intervalId);
                }
            } catch (err) {
                if (active) {
                    setError(err.message || "Não foi possível consultar a captura.");
                    clearInterval(intervalId);
                }
            } finally {
                if (active) setLoading(false);
            }
        }

        loadCapture();
        intervalId = setInterval(loadCapture, 2500);

        return () => {
            active = false;
            clearInterval(intervalId);
        };
    }, [captureId]);

    const completed = capture?.status === "COMPLETED";
    const failed = capture?.status === "FAILED";

    return (
        <div className="conclusion-layout">
            <Header />

            <PageLayout
                tag="EVIDENCE"
                title="Acompanhamento da captura"
                description="Consulte o processamento da sua evidência."
            >
                <div className="conclusion-card">
                    {loading && <p>Carregando informações da captura...</p>}

                    {error && (
                        <div className="taking-alert" role="alert">
                            {error}
                        </div>
                    )}

                    {capture && (
                        <>
                            <span className="status-badge-success">
                                {statusLabels[capture.status] || capture.status}
                            </span>

                            <h2 className="conclusion-title">
                                {capture.title}
                            </h2>

                            <p className="conclusion-id">
                                ID: {capture.id}
                            </p>

                            <p className="conclusion-description">
                                URL: {capture.url}
                            </p>

                            {!completed && !failed && (
                                <p>
                                    O processamento está em andamento.
                                    Esta página atualiza o status automaticamente.
                                </p>
                            )}

                            {completed && (
                                <p className="conclusion-description">
                                    A captura foi processada e está disponível
                                    para consulta e download.
                                </p>
                            )}

                            {failed && (
                                <p className="conclusion-description">
                                    Não foi possível processar esta captura.
                                    Você pode tentar novamente.
                                </p>
                            )}

                            <div className="conclusion-actions">
                                {completed && (
                                    <Link
                                        to={`/details?id=${encodeURIComponent(capture.id)}`}
                                        className="btn-link"
                                    >
                                        Ver detalhes
                                    </Link>
                                )}

                                <Link to="/details" className="btn-link">
                                    Meus registros
                                </Link>

                                <Link to="/taking" className="btn-link">
                                    Nova captura
                                </Link>
                            </div>
                        </>
                    )}
                </div>
            </PageLayout>

            <Footer />
        </div>
    );
}
