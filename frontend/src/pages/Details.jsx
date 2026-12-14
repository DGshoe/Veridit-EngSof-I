
import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { Header } from "../share/Header";
import { Footer } from "../share/Footer";
import { PageLayout } from "../share/PageLayout";
import {
    getCapture,
    getCaptureDownload,
    getCapturePackage,
    getCaptureReport,
    listCaptures,
    updateCaptureScope
} from "../api/evidence";
import { listOrganizations } from "../api/identity";
import { captureTypeLabel } from "../share/capture";
import "./Details.css";

const statusLabels = {
    PENDING: "Pendente",
    PROCESSING: "Processando",
    COMPLETED: "Concluído",
    FAILED: "Falhou"
};

const ARTIFACTS = {
    report: { load: getCaptureReport, error: "Não foi possível abrir o relatório." },
    package: { load: getCapturePackage, error: "Não foi possível gerar o link do pacote .zip." },
    file: { load: getCaptureDownload, error: "Não foi possível gerar o link de download." }
};

function formatDate(value) {
    if (!value) return "—";

    return new Date(value).toLocaleString("pt-BR");
}

function formatFileSize(value) {
    if (value == null) return "—";

    const bytes = Number(value);

    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1).replace(".", ",")} KB`;

    return `${(bytes / (1024 * 1024)).toFixed(1).replace(".", ",")} MB`;
}

function scopeLabel(item) {
    return item.organization ? item.organization.name : "Pessoal";
}

export function Details() {
    const [searchParams, setSearchParams] = useSearchParams();
    const captureId = searchParams.get("id");
    // ADR-014: "?org=<id>" lists the records shared with that organization.
    const organizationFilter = searchParams.get("org") || "";

    const [captures, setCaptures] = useState([]);
    const [capture, setCapture] = useState(null);
    const [organizations, setOrganizations] = useState([]);
    const [scopeTarget, setScopeTarget] = useState("");
    const [loading, setLoading] = useState(true);
    const [busy, setBusy] = useState("");
    const [copied, setCopied] = useState(false);
    const [previewUrl, setPreviewUrl] = useState("");
    const [error, setError] = useState("");
    const [notice, setNotice] = useState("");

    useEffect(() => {
        let active = true;

        listOrganizations()
            .then((list) => active && setOrganizations(list || []))
            .catch(() => active && setOrganizations([]));

        return () => {
            active = false;
        };
    }, []);

    useEffect(() => {
        setScopeTarget(capture?.organization?.id || "");
    }, [capture?.id, capture?.organization?.id]);

    // Preview of the stored file (image or video), through a short-lived signed URL.
    useEffect(() => {
        setPreviewUrl("");

        if (capture?.status !== "COMPLETED") return undefined;

        let active = true;

        getCaptureDownload(capture.id)
            .then((result) => active && setPreviewUrl(result.downloadUrl))
            .catch(() => active && setPreviewUrl(""));

        return () => {
            active = false;
        };
    }, [capture?.id, capture?.status]);

    useEffect(() => {
        let active = true;

        async function loadData() {
            setLoading(true);
            setError("");
            setNotice("");

            try {
                if (captureId) {
                    const result = await getCapture(captureId);

                    if (active) setCapture(result);
                } else {
                    const result = await listCaptures({ organization_id: organizationFilter });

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
    }, [captureId, organizationFilter]);

    function changeFilter(value) {
        setSearchParams(value ? { org: value } : {});
    }

    /** ADR-014: share the record with an organization, or make it personal again. */
    async function saveScope() {
        if (!capture) return;

        const target = scopeTarget || null;

        setBusy("scope");
        setError("");
        setNotice("");

        try {
            const updated = await updateCaptureScope(capture.id, target);

            setCapture(updated);
            setNotice(updated.organization
                ? `Registro compartilhado com ${updated.organization.name}.`
                : "Registro agora é pessoal: só você vê.");
        } catch (err) {
            setError(err.message || "Não foi possível alterar o compartilhamento.");
        } finally {
            setBusy("");
        }
    }

    /** Opens a signed URL (valid for 5 minutes): the report in the PDF viewer, the .zip as a download. */
    async function openArtifact(kind) {
        if (!capture) return;

        // Opened before the request, so the browser does not block it as a pop-up.
        const target = window.open("", "_blank");

        setBusy(kind);
        setError("");

        try {
            const result = await ARTIFACTS[kind].load(capture.id);

            if (target) {
                target.opener = null;
                target.location.href = result.downloadUrl;
            } else {
                window.location.assign(result.downloadUrl);
            }
        } catch (err) {
            target?.close();
            setError(err.message || ARTIFACTS[kind].error);
        } finally {
            setBusy("");
        }
    }

    async function copyHash() {
        try {
            await navigator.clipboard.writeText(capture.sha256);
            setCopied(true);
            setTimeout(() => setCopied(false), 2000);
        } catch {
            setError("Não foi possível copiar o hash.");
        }
    }

    const completed = capture?.status === "COMPLETED";

    return (
        <div className="details-layout">
            <Header />

            <PageLayout
                tag="REGISTROS"
                title={captureId
                    ? (capture ? `Registro Nº ${capture.code}` : "Detalhes da captura")
                    : "Registros"}
                description={
                    captureId
                        ? "Informações da evidência selecionada."
                        : organizationFilter
                            ? "Registros compartilhados com a organização."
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

                {notice && (
                    <div className="details-notice" role="status">
                        {notice}
                    </div>
                )}

                {!captureId && organizations.length > 0 && (
                    <div className="scope-filter">
                        <label htmlFor="records-scope">Mostrar</label>
                        <select
                            id="records-scope"
                            value={organizationFilter}
                            onChange={(event) => changeFilter(event.target.value)}
                        >
                            <option value="">Meus registros</option>
                            {organizations.map((org) => (
                                <option key={org.id} value={org.id}>
                                    Compartilhados com {org.name}
                                </option>
                            ))}
                        </select>
                    </div>
                )}

                {!loading && !captureId && !error && (
                    <div className="details-content">
                        {captures.length === 0 && (
                            <div className="details-card">
                                {organizationFilter ? (
                                    <p>Nenhum registro foi compartilhado com esta organização ainda.</p>
                                ) : (
                                    <>
                                        <p>Você ainda não possui capturas.</p>

                                        <Link to="/taking" className="btn-primary">
                                            Criar primeira captura
                                        </Link>
                                    </>
                                )}
                            </div>
                        )}

                        {captures.map((item) => (
                            <div className="details-card" key={item.id}>
                                <span className="details-code">Registro Nº {item.code}</span>
                                <span className={`scope-badge${item.organization ? " shared" : ""}`}>
                                    {scopeLabel(item)}
                                </span>

                                <h3 className="details-title">
                                    {item.title}
                                </h3>

                                <p>{item.url}</p>

                                <ul className="details-list">
                                    <li>
                                        <span>Tipo</span>
                                        <strong>{captureTypeLabel(item.type)}</strong>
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
                                    {!item.isOwner && (
                                        <li>
                                            <span>Autor</span>
                                            <strong>{item.author?.name || "—"}</strong>
                                        </li>
                                    )}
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

                            {completed && (
                                <>
                                    {previewUrl && (
                                        <div className="capture-preview">
                                            {capture.type === "VIDEO" ? (
                                                <video
                                                    src={previewUrl}
                                                    controls
                                                    preload="metadata"
                                                    aria-label={`Vídeo da captura ${capture.title}`}
                                                />
                                            ) : (
                                                <img
                                                    src={previewUrl}
                                                    alt={`Captura da página ${capture.url}`}
                                                />
                                            )}
                                        </div>
                                    )}

                                    <div className="record-actions">
                                        <button
                                            type="button"
                                            className="btn-primary"
                                            onClick={() => openArtifact("report")}
                                            disabled={busy !== "" || !capture.reportAvailable}
                                        >
                                            {busy === "report" ? "Abrindo..." : "Ver relatório (PDF)"}
                                        </button>

                                        <button
                                            type="button"
                                            className="btn-secondary"
                                            onClick={() => openArtifact("package")}
                                            disabled={busy !== "" || !capture.packageAvailable}
                                        >
                                            {busy === "package" ? "Preparando..." : "Baixar .zip"}
                                        </button>

                                        <button
                                            type="button"
                                            className="btn-voltar"
                                            onClick={() => openArtifact("file")}
                                            disabled={busy !== ""}
                                        >
                                            {busy === "file" ? "Preparando..." : `Abrir ${capture.fileName || "arquivo"}`}
                                        </button>
                                    </div>

                                    {capture.files?.length > 0 && (
                                        <>
                                            <h4 className="integrity-title">Arquivos e integridade</h4>

                                            <table className="integrity-table">
                                                <thead>
                                                    <tr>
                                                        <th>Arquivo</th>
                                                        <th>Tamanho</th>
                                                        <th>Hash SHA-256</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    {capture.files.map((file) => (
                                                        <tr key={file.name}>
                                                            <td>{file.name}</td>
                                                            <td>{formatFileSize(file.size)}</td>
                                                            <td className="hash">{file.sha256}</td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>

                                            <p className="integrity-note">
                                                O pacote .zip traz todos esses arquivos e o SHA256SUMS.txt
                                                para conferir que nada foi alterado depois da coleta.
                                            </p>
                                        </>
                                    )}
                                </>
                            )}

                            {capture.status === "FAILED" && (
                                <p>
                                    Não foi possível concluir esta captura. Os créditos
                                    debitados voltaram para o saldo de quem a solicitou.
                                </p>
                            )}

                            {!completed && capture.status !== "FAILED" && (
                                <p>
                                    O registro ainda está em processamento.{" "}
                                    <Link to={`/conclusion?id=${encodeURIComponent(capture.id)}`}>
                                        Acompanhar
                                    </Link>
                                </p>
                            )}
                        </div>

                        <div className="details-card">
                            <h3 className="details-title">Metadados</h3>

                            <ul className="details-list">
                                <li>
                                    <span>Registro</span>
                                    <strong>Nº {capture.code}</strong>
                                </li>
                                <li>
                                    <span>Formato</span>
                                    <strong>{captureTypeLabel(capture.type)}</strong>
                                </li>
                                <li>
                                    <span>Status</span>
                                    <strong>
                                        {statusLabels[capture.status] || capture.status}
                                    </strong>
                                </li>
                                <li>
                                    <span>Início da coleta</span>
                                    <strong>{formatDate(capture.startedAt)}</strong>
                                </li>
                                <li>
                                    <span>Fim da coleta</span>
                                    <strong>{formatDate(capture.finishedAt)}</strong>
                                </li>
                                {capture.finalUrl && capture.finalUrl !== capture.url && (
                                    <li>
                                        <span>Endereço final</span>
                                        <strong className="break">{capture.finalUrl}</strong>
                                    </li>
                                )}
                                <li>
                                    <span>IP do servidor do site</span>
                                    <strong>{capture.serverIp || "—"}</strong>
                                </li>
                                <li>
                                    <span>Navegador</span>
                                    <strong>{capture.browserVersion || "—"}</strong>
                                </li>
                                <li>
                                    <span>ID</span>
                                    <strong className="break">{capture.id}</strong>
                                </li>
                                <li>
                                    <span>Autor</span>
                                    <strong>{capture.isOwner ? "Você" : (capture.author?.name || "—")}</strong>
                                </li>
                                <li>
                                    <span>Visível para</span>
                                    <strong>
                                        {capture.organization
                                            ? `Membros de ${capture.organization.name}`
                                            : "Só o autor"}
                                    </strong>
                                </li>
                            </ul>

                            {capture.canChangeScope && (
                                <div className="scope-editor">
                                    <label htmlFor="capture-share">Compartilhamento</label>
                                    <select
                                        id="capture-share"
                                        value={scopeTarget}
                                        onChange={(event) => setScopeTarget(event.target.value)}
                                        disabled={busy !== ""}
                                    >
                                        {capture.isOwner && (
                                            <option value="">Pessoal (só você)</option>
                                        )}
                                        {!capture.isOwner && (
                                            <option value="">Devolver ao autor (pessoal)</option>
                                        )}
                                        {capture.isOwner && organizations.map((org) => (
                                            <option key={org.id} value={org.id}>{org.name}</option>
                                        ))}
                                        {!capture.isOwner && capture.organization && (
                                            <option value={capture.organization.id}>
                                                {capture.organization.name}
                                            </option>
                                        )}
                                    </select>
                                    <button
                                        type="button"
                                        className="btn-secondary"
                                        onClick={saveScope}
                                        disabled={busy !== "" || scopeTarget === (capture.organization?.id || "")}
                                    >
                                        {busy === "scope" ? "Salvando..." : "Salvar"}
                                    </button>
                                </div>
                            )}

                            {capture.sha256 && (
                                <button type="button" className="btn-voltar copy-hash" onClick={copyHash}>
                                    {copied ? "Hash copiado" : "Copiar hash da captura"}
                                </button>
                            )}

                            <div className="details-actions">
                                <Link
                                    to={capture.organization && !capture.isOwner
                                        ? `/details?org=${encodeURIComponent(capture.organization.id)}`
                                        : "/details"}
                                    className="btn-voltar"
                                >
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
