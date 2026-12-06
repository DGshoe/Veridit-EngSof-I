
import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { Header } from "../share/Header";
import { Footer } from "../share/Footer";
import { PageLayout } from "../share/PageLayout";
import {
    getCapture,
    getCaptureDownload,
    listCaptures
} from "../api/evidence";
import "./Details.css";

const statusLabels = {
    PENDING: "Pendente",
    PROCESSING: "Processando",
    COMPLETED: "Concluído",
    FAILED: "Falhou"
};

function formatDate(value) {
    if (!value) return "—";

    return new Date(value).toLocaleString("pt-BR");
}

function formatFileSize(value) {
    if (value == null) return "—";

    const bytes = Number(value);

    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(2)} KB`;

    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

export function Details() {
    const [searchParams] = useSearchParams();
    const captureId = searchParams.get("id");

    const [captures, setCaptures] = useState([]);
    const [capture, setCapture] = useState(null);
    const [loading, setLoading] = useState(true);
    const [downloading, setDownloading] = useState(false);
    const [error, setError] = useState("");

    useEffect(() => {
        let active = true;

        async function loadData() {
            setLoading(true);
            setError("");

            try {
                if (captureId) {
                    const result = await getCapture(captureId);

                    if (active) setCapture(result);
                } else {
                    const result = await listCaptures();

                    if (active) {
                        setCaptures(result.captures);
                    }
                }
            } catch (err) {
                if (active) {
                    setError(err.message || "Não foi possível carregar os registros.");
                }
            } finally {
                if (active) setLoading(false);
            }
        }

        loadData();

        return () => {
            active = false;
        };
    }, [captureId]);

    async function handleDownload() {
        if (!capture) return;

        setDownloading(true);
        setError("");

        try {
            const result = await getCaptureDownload(capture.id);
            window.open(result.downloadUrl, "_blank", "noopener,noreferrer");
        } catch (err) {
            setError(err.message || "Não foi possível gerar o link de download.");
        } finally {
            setDownloading(false);
        }
    }

    return (
        <div className="details-layout">
            <Header />

            <PageLayout
                tag="REGISTROS"
                title={captureId ? "Detalhes da captura" : "Meus registros"}
                description={
                    captureId
                        ? "Informações da evidência selecionada."
                        : "Histórico das suas capturas."
                }
                action={
                    <Link to="/taking" className="btn-voltar">
                        Nova captura
                    </Link>
                }
            >
                {loading && <p>Carregando...</p>}

                {error && (
                    <div className="taking-alert" role="alert">
                        {error}
                    </div>
                )}

                {!loading && !captureId && !error && (
                    <div className="details-content">
                        {captures.length === 0 && (
                            <div className="details-card">
                                <p>Você ainda não possui capturas.</p>

                                <Link to="/taking" className="btn-primary">
                                    Criar primeira captura
                                </Link>
                            </div>
                        )}

                        {captures.map((item) => (
                            <div className="details-card" key={item.id}>
                                <h3 className="details-title">
                                    {item.title}
                                </h3>

                                <p>{item.url}</p>

                                <ul className="details-list">
                                    <li>
                                        <span>Tipo</span>
                                        <strong>{item.type}</strong>
                                    </li>
                                    <li>
                                        <span>Status</span>
                                        <strong>
                                            {statusLabels[item.status] || item.status}
                                        </strong>
                                    </li>
                                    <li>
                                        <span>Criação</span>
                                        <strong>{formatDate(item.createdAt)}</strong>
                                    </li>
                                </ul>

                                <div className="details-actions">
                                    <Link
                                        to={`/details?id=${encodeURIComponent(item.id)}`}
                                        className="btn-primary"
                                    >
                                        Ver detalhes
                                    </Link>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {!loading && captureId && capture && (
                    <div className="details-content">
                        <div className="details-card">
                            <h3 className="details-title">
                                {capture.title}
                            </h3>

                            <div className="browser-url">
                                {capture.url}
                            </div>

                            {capture.status === "COMPLETED" ? (
                                <>
                                    <p>
                                        Arquivo: {capture.fileName || "—"}
                                    </p>

                                    <p>
                                        Tipo: {capture.mimeType || "—"}
                                    </p>

                                    <p>
                                        Tamanho: {formatFileSize(capture.fileSize)}
                                    </p>

                                    <button
                                        className="btn-primary"
                                        onClick={handleDownload}
                                        disabled={downloading}
                                    >
                                        {downloading
                                            ? "Preparando download..."
                                            : "Baixar evidência"}
                                    </button>
                                </>
                            ) : (
                                <p>
                                    O arquivo ainda não está disponível.
                                </p>
                            )}
                        </div>

                        <div className="details-card">
                            <h3 className="details-title">Metadados</h3>

                            <ul className="details-list">
                                <li>
                                    <span>ID</span>
                                    <strong>{capture.id}</strong>
                                </li>
                                <li>
                                    <span>Tipo</span>
                                    <strong>{capture.type}</strong>
                                </li>
                                <li>
                                    <span>Status</span>
                                    <strong>
                                        {statusLabels[capture.status] || capture.status}
                                    </strong>
                                </li>
                                <li>
                                    <span>Início</span>
                                    <strong>{formatDate(capture.startedAt)}</strong>
                                </li>
                                <li>
                                    <span>Conclusão</span>
                                    <strong>{formatDate(capture.finishedAt)}</strong>
                                </li>
                                <li>
                                    <span>Criado em</span>
                                    <strong>{formatDate(capture.createdAt)}</strong>
                                </li>
                            </ul>

                            <div className="details-actions">
                                <Link to="/details" className="btn-voltar">
                                    Voltar ao histórico
                                </Link>
                            </div>
                        </div>
                    </div>
                )}
            </PageLayout>

            <Footer />
        </div>
    );
}
