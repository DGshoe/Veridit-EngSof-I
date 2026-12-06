
import { useState } from "react";
import { useNavigate } from "react-router-dom";
import { Header } from "../share/Header";
import { Footer } from "../share/Footer";
import { PageLayout } from "../share/PageLayout";
import { createCapture } from "../api/evidence";
import "./Taking.css";

export function Taking() {
    const navigate = useNavigate();

    const [url, setUrl] = useState("");
    const [title, setTitle] = useState("");
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState("");

    async function handleSubmit(event) {
        event.preventDefault();

        setError("");
        setLoading(true);

        try {
            const response = await createCapture({
                url: url.trim(),
                title: title.trim(),
                type: "IMAGE"
            });

            navigate(`/conclusion?id=${encodeURIComponent(response.id)}`);
        } catch (err) {
            setError(err.message || "Não foi possível iniciar a captura.");
        } finally {
            setLoading(false);
        }
    }

    return (
        <div className="taking-layout">
            <Header />

            <PageLayout
                tag="CAPTURA"
                title="Nova captura"
                description="Informe a página que deseja registrar."
            >
                <div className="taking-content">
                    <div className="taking-card">
                        <h2 className="taking-title">Registrar página</h2>

                        <form onSubmit={handleSubmit}>
                            <label htmlFor="capture-title">
                                Título
                            </label>

                            <input
                                id="capture-title"
                                type="text"
                                value={title}
                                onChange={(event) => setTitle(event.target.value)}
                                placeholder="Ex.: Página institucional"
                                maxLength={255}
                                required
                            />

                            <label htmlFor="capture-url">
                                URL da página
                            </label>

                            <input
                                id="capture-url"
                                type="url"
                                value={url}
                                onChange={(event) => setUrl(event.target.value)}
                                placeholder="https://example.com"
                                required
                            />

                            <p>
                                A captura será realizada em segundo plano.
                                Você poderá acompanhar o processamento na próxima tela.
                            </p>

                            {error && (
                                <div className="taking-alert" role="alert">
                                    {error}
                                </div>
                            )}

                            <div className="taking-actions">
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={loading}
                                >
                                    {loading ? "Enviando..." : "Iniciar captura"}
                                </button>
                            </div>
                        </form>
                    </div>

                    <div className="taking-card">
                        <span className="status-badge">
                            Captura de imagem
                        </span>

                        <h2 className="taking-title">Como funciona?</h2>

                        <p className="taking-description">
                            O Evidence acessa a URL informada, gera uma imagem
                            da página e armazena o arquivo para consulta posterior.
                        </p>

                        <div className="taking-alert">
                            Nesta versão, somente capturas de imagem estão disponíveis.
                        </div>
                    </div>
                </div>
            </PageLayout>

            <Footer />
        </div>
    );
}
