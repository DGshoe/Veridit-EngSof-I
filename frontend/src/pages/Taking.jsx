
import { useEffect, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import { Header } from "../share/Header";
import { Footer } from "../share/Footer";
import { PageLayout } from "../share/PageLayout";
import { createCapture } from "../api/evidence";
import {
    getBalance,
    getCaptureCosts,
    notifyWalletChanged,
    WALLET_CHANGED_EVENT
} from "../api/commerce";
import { listOrganizations } from "../api/identity";
import { CAPTURE_FORMATS, captureFormat, creditsLabel } from "../share/capture";
import "./Taking.css";

export function Taking() {
    const navigate = useNavigate();

    const [url, setUrl] = useState("");
    const [title, setTitle] = useState("");
    const [type, setType] = useState("IMAGE");
    const [costs, setCosts] = useState(null);
    const [balance, setBalance] = useState(null);
    const [organizations, setOrganizations] = useState([]);
    const [organizationId, setOrganizationId] = useState("");
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState("");

    useEffect(() => {
        let active = true;

        // ADR-014: the record can be shared with an organization the user belongs to.
        listOrganizations()
            .then((list) => active && setOrganizations(list || []))
            .catch(() => active && setOrganizations([]));

        getCaptureCosts()
            .then((value) => active && setCosts(value))
            .catch(() => active && setCosts(null));

        const loadBalance = () => getBalance()
            .then((value) => active && setBalance(value))
            .catch(() => active && setBalance(null));

        loadBalance();
        window.addEventListener(WALLET_CHANGED_EVENT, loadBalance);

        return () => {
            active = false;
            window.removeEventListener(WALLET_CHANGED_EVENT, loadBalance);
        };
    }, []);

    const format = captureFormat(type);
    const costOf = (item) => costs?.[item.costKey];
    const cost = costOf(format);
    const known = cost != null && balance != null;
    const insufficient = known && balance < cost;

    async function handleSubmit(event) {
        event.preventDefault();

        setError("");
        setLoading(true);

        try {
            const response = await createCapture({
                url: url.trim(),
                title: title.trim(),
                type,
                ...(organizationId ? { organization_id: organizationId } : {})
            });

            notifyWalletChanged();
            navigate(`/conclusion?id=${encodeURIComponent(response.id)}`);
        } catch (err) {
            setError(
                err.errors?.balance?.[0] ||
                err.message ||
                "Não foi possível iniciar a captura."
            );
            if (err.status === 422) notifyWalletChanged();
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

                            {organizations.length > 0 && (
                                <>
                                    <label htmlFor="capture-scope">
                                        Registrar para
                                    </label>

                                    <select
                                        id="capture-scope"
                                        value={organizationId}
                                        onChange={(event) => setOrganizationId(event.target.value)}
                                    >
                                        <option value="">Só para mim (pessoal)</option>
                                        {organizations.map((org) => (
                                            <option key={org.id} value={org.id}>
                                                {org.name} (todos os membros veem)
                                            </option>
                                        ))}
                                    </select>
                                </>
                            )}

                            <fieldset className="capture-formats">
                                <legend>Formato</legend>

                                {CAPTURE_FORMATS.map((item) => (
                                    <label
                                        key={item.type}
                                        className={`capture-format${type === item.type ? " is-selected" : ""}`}
                                    >
                                        <input
                                            type="radio"
                                            name="capture-type"
                                            value={item.type}
                                            checked={type === item.type}
                                            onChange={() => setType(item.type)}
                                        />
                                        <span className="capture-format-name">{item.label}</span>
                                        <span className="capture-format-description">{item.description}</span>
                                        <span className="capture-format-cost">
                                            {costOf(item) != null ? creditsLabel(costOf(item)) : "—"}
                                        </span>
                                    </label>
                                ))}
                            </fieldset>

                            <div className="capture-summary">
                                <div>
                                    <span>Será debitado</span>
                                    <strong>{cost != null ? creditsLabel(cost) : "—"}</strong>
                                </div>
                                <div>
                                    <span>Saldo após</span>
                                    <strong>{known && !insufficient ? creditsLabel(balance - cost) : "—"}</strong>
                                </div>
                            </div>

                            {insufficient && (
                                <div className="taking-alert" role="alert">
                                    Saldo insuficiente: você tem {creditsLabel(balance)} e
                                    esta captura custa {creditsLabel(cost)}.{" "}
                                    <Link to="/packages">Comprar créditos</Link>
                                </div>
                            )}

                            {error && (
                                <div className="taking-alert" role="alert">
                                    {error}
                                </div>
                            )}

                            <div className="taking-actions">
                                <button
                                    type="submit"
                                    className="btn-primary"
                                    disabled={loading || insufficient}
                                >
                                    {loading ? "Enviando..." : "Iniciar captura"}
                                </button>
                            </div>

                            <p className="capture-note">
                                A captura é feita em segundo plano e usa créditos do seu saldo,
                                mesmo quando compartilhada com a organização. Se ela falhar,
                                os créditos voltam automaticamente.
                            </p>
                        </form>
                    </div>

                    <div className="taking-card">
                        <span className="status-badge">
                            {format.label}
                        </span>

                        <h2 className="taking-title">Como funciona?</h2>

                        {type === "VIDEO" ? (
                            <p className="taking-description">
                                O Evidence acessa a URL informada a partir do servidor,
                                grava a página carregando e rolando até o fim e guarda
                                o vídeo (WebM) para consulta e download.
                            </p>
                        ) : (
                            <p className="taking-description">
                                O Evidence acessa a URL informada a partir do servidor,
                                gera uma imagem da página inteira e guarda o arquivo
                                (PNG) para consulta e download.
                            </p>
                        )}

                        <div className="taking-alert">
                            Você acompanha o processamento na próxima tela.
                        </div>
                    </div>
                </div>
            </PageLayout>

            <Footer />
        </div>
    );
}
