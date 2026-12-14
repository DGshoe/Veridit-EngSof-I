
import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { Header } from "../share/Header";
import { Footer } from "../share/Footer";
import { PageLayout } from "../share/PageLayout";
import { getCapture } from "../api/evidence";
import { notifyWalletChanged } from "../api/commerce";
import { captureFormat, captureTypeLabel } from "../share/capture";
import "./Conclusion.css";

const statusLabels = {
    PENDING: "Aguardando processamento",
    COMPLETED: "Captura concluída",
    FAILED: "Falha no processamento"
};

function statusLabel(capture) {
    if (capture.status === "PROCESSING") {
        return captureFormat(capture.type)?.processingLabel || "Processando";
    }

    return statusLabels[capture.status] || capture.status;
}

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

                if (result.status === "FAILED") {
                    // The credits were refunded: refresh the balance in the header.
                    notifyWalletChanged();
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
                                {statusLabel(capture)}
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

                            <p className="conclusion-description">
                                Formato: {captureTypeLabel(capture.type)}
                            </p>

                            {!completed && !failed && (
                                <p>
                                    O processamento está em andamento
                                    {capture.type === "VIDEO" && " (a gravação leva alguns segundos)"}.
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
                                    Os créditos debitados voltaram para o seu
                                    saldo. Você pode tentar novamente.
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
