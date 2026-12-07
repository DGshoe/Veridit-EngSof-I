import { useCallback, useEffect, useMemo, useState } from 'react';
import { Link, useLocation, useNavigate, useParams } from 'react-router-dom';
import { Header } from '../share/Header';
import { Footer } from '../share/Footer';
import { PageLayout } from '../share/PageLayout';
import { Alert, FormField } from '../share/FormField';
import { useAuth } from '../auth/AuthContext';
import {
  cancelInvitation, changeMemberRole, deactivateOrganization, getOrganization, inviteMember, listInvitations,
  listMembers, removeMember, transferOwnership, updateOrganization,
} from '../api/identity';
import { getBalance, listTransfers, notifyWalletChanged, transferCredits } from '../api/commerce';
import {
  ASSIGNABLE_ROLES, canManage, credits, errorMessage, formatDateTime, isManager, maskCnpj, newIdempotencyKey, ROLE_LABELS,
} from '../share/organization';
import './Organizations.css';

/**
 * ADR-013/014 — one organization: data (name, CNPJ), members and roles,
 * invitations, credit transfers between members, and owner actions.
 * Buttons follow the same rules as the API (OrganizationPolicy); the API
 * always has the last word.
 */
export function OrganizationDetail() {
  const { id } = useParams();
  const { user } = useAuth();
  const location = useLocation();
  const navigate = useNavigate();

  const [organization, setOrganization] = useState(undefined); // undefined = loading, null = not available
  const [members, setMembers] = useState([]);
  const [invitations, setInvitations] = useState([]);
  const [loadError, setLoadError] = useState('');
  const [notice, setNotice] = useState(location.state?.notice || '');
  const [actionError, setActionError] = useState('');

  const myRole = organization?.my_role ?? null;
  const manager = isManager(myRole);
  const active = organization?.status === 'ativa';

  const load = useCallback(async () => {
    try {
      const [org, list] = await Promise.all([getOrganization(id), listMembers(id)]);
      setOrganization(org);
      setMembers(list);
      setInvitations(isManager(org.my_role) ? await listInvitations(id).catch(() => []) : []);
    } catch (e) {
      setOrganization(null);
      setLoadError(e.status === 403 || e.status === 404 ? 'Organização não encontrada, ou você não faz parte dela.' : e.message);
    }
  }, [id]);

  useEffect(() => { load(); }, [load]);

  /** Runs an action, shows its result and reloads the page data. */
  async function run(action, successMessage) {
    setNotice('');
    setActionError('');
    try {
      await action();
      if (successMessage) setNotice(successMessage);
      await load();
      return true;
    } catch (e) {
      setActionError(errorMessage(e));
      return false;
    }
  }

  if (organization === undefined) {
    return <Shell><PageLayout tag="ORGANIZAÇÃO" title="Carregando…" /></Shell>;
  }

  if (organization === null) {
    return (
      <Shell>
        <PageLayout tag="ORGANIZAÇÃO" title="Organização indisponível" description={loadError}>
          <Link to="/organizacoes" className="org-btn-secondary">Voltar às organizações</Link>
        </PageLayout>
      </Shell>
    );
  }

  const others = members.filter((m) => m.user.id !== user?.id);

  return (
    <Shell>
      <PageLayout
        tag="ORGANIZAÇÃO"
        title={organization.name}
        description={`CNPJ ${organization.cnpj || 'não informado'} · ${organization.members_count} ${organization.members_count === 1 ? 'membro' : 'membros'}${myRole ? ` · você é ${ROLE_LABELS[myRole].toLowerCase()}` : ''}`}
        action={<Link to="/organizacoes" className="org-btn-link">← Minhas organizações</Link>}
      >
        <div className="org-stack">
          {!active && <Alert>Esta organização foi desativada em {formatDateTime(organization.deactivated_at)}.</Alert>}
          {notice && <Alert type="success">{notice}</Alert>}
          {actionError && <Alert>{actionError}</Alert>}

          {active && manager && !organization.cnpj && (
            <p className="org-warning">Esta organização foi criada antes do CNPJ ser obrigatório. Informe o CNPJ em “Dados da organização”.</p>
          )}

          <div className="org-columns">
            <div className="org-stack">
              <MembersSection
                organization={organization} members={members} myRole={myRole} meId={user?.id} active={active} run={run}
              />
              {active && manager && (
                <InvitationsSection organizationId={id} invitations={invitations} myRole={myRole} run={run} />
              )}
              {active && myRole && (
                <TransfersSection organizationId={id} recipients={others} members={members} />
              )}
            </div>

            <div className="org-stack">
              <InfoSection organization={organization} editable={active && manager} run={run} />
              {active && myRole && (
                <DangerZone
                  organization={organization} myRole={myRole} meId={user?.id} others={others} run={run}
                  onLeft={(message) => navigate('/organizacoes', { replace: true, state: { notice: message } })}
                />
              )}
            </div>
          </div>
        </div>
      </PageLayout>
    </Shell>
  );
}

function Shell({ children }) {
  return (
    <div className="org-layout">
      <Header />
      {children}
      <Footer />
    </div>
  );
}

// ---- organization data -------------------------------------------------------

function InfoSection({ organization, editable, run }) {
  const [editing, setEditing] = useState(false);
  const [form, setForm] = useState({ name: '', cnpj: '' });
  const [errors, setErrors] = useState({});
  const [saving, setSaving] = useState(false);

  function startEditing() {
    setForm({ name: organization.name, cnpj: organization.cnpj || '' });
    setErrors({});
    setEditing(true);
  }

  async function handleSave(event) {
    event.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      await updateOrganization(organization.id, form);
      await run(() => Promise.resolve(), 'Dados da organização atualizados.');
      setEditing(false);
    } catch (e) {
      setErrors(e.status === 422 ? e.errors : { name: [e.message] });
    } finally {
      setSaving(false);
    }
  }

  return (
    <section className="org-card">
      <h3 className="org-card-title">Dados da organização</h3>
      {!editing ? (
        <>
          <dl className="org-data">
            <div><dt>Nome</dt><dd>{organization.name}</dd></div>
            <div><dt>CNPJ</dt><dd>{organization.cnpj || 'Não informado'}</dd></div>
            <div><dt>Criada em</dt><dd>{formatDateTime(organization.created_at)}</dd></div>
          </dl>
          {editable && <button type="button" className="org-btn-secondary org-mt" onClick={startEditing}>Editar dados</button>}
        </>
      ) : (
        <form className="org-form" onSubmit={handleSave} noValidate>
          <FormField label="Nome" name="name" value={form.name} errors={errors} maxLength={150}
            onInput={(e) => setForm({ ...form, name: e.currentTarget.value })} />
          <FormField label="CNPJ" name="cnpj" value={form.cnpj} errors={errors} autoComplete="off" placeholder="00.000.000/0000-00"
            onInput={(e) => setForm({ ...form, cnpj: maskCnpj(e.currentTarget.value) })} />
          <div className="org-actions">
            <button type="submit" className="org-btn-primary" disabled={saving}>{saving ? 'Salvando…' : 'Salvar'}</button>
            <button type="button" className="org-btn-secondary" onClick={() => setEditing(false)}>Cancelar</button>
          </div>
        </form>
      )}
    </section>
  );
}

// ---- members -------------------------------------------------------------------

function MembersSection({ organization, members, myRole, meId, active, run }) {
  const [busy, setBusy] = useState(null);

  async function act(userId, action, message) {
    setBusy(userId);
    await run(action, message);
    setBusy(null);
  }

  return (
    <section className="org-card">
      <h3 className="org-card-title">Membros</h3>
      <ul className="org-list">
        {members.map((m) => {
          const isMe = m.user.id === meId;
          const canChangeRole = active && myRole === 'proprietario' && m.role !== 'proprietario';
          const canRemove = active && !isMe && canManage(myRole, m.role);

          return (
            <li key={m.user.id} className="org-list-item">
              <div className="org-list-text">
                <strong>{m.user.name}{isMe && ' (você)'}</strong>
                <span>{m.user.email} · desde {formatDateTime(m.joined_at)}</span>
              </div>
              <div className="org-actions">
                {canChangeRole ? (
                  <select
                    className="org-select" value={m.role} disabled={busy === m.user.id} aria-label={`Cargo de ${m.user.name}`}
                    onChange={(e) => act(m.user.id, () => changeMemberRole(organization.id, m.user.id, e.currentTarget.value),
                      `Cargo de ${m.user.name} alterado.`)}
                  >
                    {ASSIGNABLE_ROLES.map((r) => <option key={r} value={r}>{ROLE_LABELS[r]}</option>)}
                  </select>
                ) : (
                  <span className={`org-badge org-badge-${m.role}`}>{ROLE_LABELS[m.role]}</span>
                )}
                {canRemove && (
                  <button
                    type="button" className="org-btn-danger-link" disabled={busy === m.user.id}
                    onClick={() => window.confirm(`Remover ${m.user.name} da organização?`)
                      && act(m.user.id, () => removeMember(organization.id, m.user.id), `${m.user.name} foi removido(a).`)}
                  >
                    Remover
                  </button>
                )}
              </div>
            </li>
          );
        })}
      </ul>
    </section>
  );
}

// ---- invitations ---------------------------------------------------------------

function InvitationsSection({ organizationId, invitations, myRole, run }) {
  const roles = myRole === 'proprietario' ? ASSIGNABLE_ROLES : ['membro'];
  const [form, setForm] = useState({ email: '', role: 'membro' });
  const [errors, setErrors] = useState({});
  const [sending, setSending] = useState(false);

  async function handleInvite(event) {
    event.preventDefault();
    setSending(true);
    setErrors({});
    try {
      const { message } = await inviteMember(organizationId, form);
      setForm({ email: '', role: 'membro' });
      await run(() => Promise.resolve(), `${message || 'Convite enviado.'} A pessoa recebe um e-mail e aceita pelo Veridit.`);
    } catch (e) {
      setErrors(e.status === 422 ? e.errors : { email: [e.message] });
    } finally {
      setSending(false);
    }
  }

  return (
    <section className="org-card">
      <h3 className="org-card-title">Convidar membro</h3>
      <form className="org-form" onSubmit={handleInvite} noValidate>
        <div className="org-form-grid org-form-grid-invite">
          <FormField label="E-mail" name="email" type="email" value={form.email} errors={errors} required
            placeholder="pessoa@exemplo.com" hint="A pessoa precisa ter cadastro no Veridit."
            onInput={(e) => setForm({ ...form, email: e.currentTarget.value })} />
          <div className={`input-group ${errors.role ? 'has-error' : ''}`}>
            <label htmlFor="field-role">Cargo</label>
            <select id="field-role" className="org-select org-select-full" value={form.role}
              onChange={(e) => setForm({ ...form, role: e.currentTarget.value })}>
              {roles.map((r) => <option key={r} value={r}>{ROLE_LABELS[r]}</option>)}
            </select>
            {errors.role && <small className="field-error">{errors.role.join(' ')}</small>}
          </div>
        </div>
        <button type="submit" className="org-btn-primary" disabled={sending || !form.email}>{sending ? 'Enviando…' : 'Enviar convite'}</button>
      </form>

      {invitations.length > 0 && (
        <>
          <h4 className="org-subtitle">Convites pendentes</h4>
          <ul className="org-list">
            {invitations.map((inv) => (
              <li key={inv.id} className="org-list-item">
                <div className="org-list-text">
                  <strong>{inv.invited_user.name}</strong>
                  <span>{inv.invited_user.email} · {ROLE_LABELS[inv.role]} · expira em {formatDateTime(inv.expires_at)}</span>
                </div>
                {canManage(myRole, inv.role) && (
                  <button type="button" className="org-btn-danger-link"
                    onClick={() => run(() => cancelInvitation(organizationId, inv.id), 'Convite cancelado.')}>
                    Cancelar
                  </button>
                )}
              </li>
            ))}
          </ul>
        </>
      )}
    </section>
  );
}

// ---- credit transfers (ADR-014) ------------------------------------------------

function TransfersSection({ organizationId, recipients, members }) {
  const [recipient, setRecipient] = useState('');
  const [amount, setAmount] = useState('');
  const [round, setRound] = useState(0);
  const [balance, setBalance] = useState(null);
  const [history, setHistory] = useState(null);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState({ type: '', text: '' });
  const [sending, setSending] = useState(false);

  // Same key while the form is unchanged: a retry after a network error never sends twice.
  const idempotencyKey = useMemo(() => newIdempotencyKey('transf'), [recipient, amount, round]);

  const names = useMemo(() => Object.fromEntries(members.map((m) => [m.user.id, m.user.name])), [members]);

  const loadData = useCallback(() => {
    getBalance().then(setBalance).catch(() => setBalance(null));
    listTransfers({ organizationId }).then((res) => setHistory(res.data)).catch(() => setHistory([]));
  }, [organizationId]);

  useEffect(loadData, [loadData]);

  async function handleTransfer(event) {
    event.preventDefault();
    const value = Number(amount);
    const target = names[recipient];
    if (!recipient || !Number.isInteger(value) || value < 1) return;
    if (!window.confirm(`Transferir ${credits(value)} para ${target}? Os créditos saem do seu saldo.`)) return;

    setSending(true);
    setErrors({});
    setMessage({ type: '', text: '' });
    try {
      const result = await transferCredits({ organizationId, recipientUserId: recipient, amount: value, idempotencyKey });
      setMessage({ type: 'success', text: `${credits(value)} enviados para ${target}. Seu saldo agora é de ${credits(result.balance)}.` });
      setAmount('');
      setRound((n) => n + 1);
      notifyWalletChanged();
      loadData();
    } catch (e) {
      if (e.status === 422 && e.errors?.recipient_user_id) setErrors(e.errors);
      setMessage({ type: 'error', text: errorMessage(e) });
    } finally {
      setSending(false);
    }
  }

  return (
    <section className="org-card">
      <h3 className="org-card-title">Compartilhar créditos</h3>
      <p className="org-hint org-hint-top">
        Envie créditos do seu saldo para outro membro desta organização.
        Seu saldo: <b>{balance === null ? '—' : credits(balance)}</b>.
      </p>

      {recipients.length === 0 ? (
        <p className="org-hint">Convide outros membros para poder compartilhar créditos.</p>
      ) : (
        <form className="org-form" onSubmit={handleTransfer} noValidate>
          {message.text && <Alert type={message.type}>{message.text}</Alert>}
          <div className="org-form-grid org-form-grid-invite">
            <div className={`input-group ${errors.recipient_user_id ? 'has-error' : ''}`}>
              <label htmlFor="field-recipient">Para</label>
              <select id="field-recipient" className="org-select org-select-full" value={recipient}
                onChange={(e) => setRecipient(e.currentTarget.value)}>
                <option value="">Escolha um membro</option>
                {recipients.map((m) => <option key={m.user.id} value={m.user.id}>{m.user.name}</option>)}
              </select>
            </div>
            <FormField label="Créditos" name="amount" type="number" min="1" max="10000" step="1" value={amount} errors={errors}
              onInput={(e) => setAmount(e.currentTarget.value)} />
          </div>
          <button type="submit" className="org-btn-primary" disabled={sending || !recipient || !(Number(amount) >= 1)}>
            {sending ? 'Transferindo…' : 'Transferir créditos'}
          </button>
        </form>
      )}

      <h4 className="org-subtitle">Histórico nesta organização</h4>
      {history === null && <p className="org-hint">Carregando…</p>}
      {history?.length === 0 && <p className="org-hint">Nenhuma transferência ainda.</p>}
      {history?.length > 0 && (
        <ul className="org-list">
          {history.map((t) => {
            const sent = t.direction === 'enviada';
            const other = sent ? t.recipient_user_id : t.sender_user_id;
            return (
              <li key={t.id} className="org-list-item">
                <div className="org-list-text">
                  <strong>{sent ? `Enviado para ${names[other] || 'ex-membro'}` : `Recebido de ${names[other] || 'ex-membro'}`}</strong>
                  <span>{formatDateTime(t.created_at)}</span>
                </div>
                <span className={sent ? 'org-amount-out' : 'org-amount-in'}>{sent ? '−' : '+'}{credits(t.amount)}</span>
              </li>
            );
          })}
        </ul>
      )}
    </section>
  );
}

// ---- owner actions / leave -----------------------------------------------------

function DangerZone({ organization, myRole, meId, others, run, onLeft }) {
  const [newOwner, setNewOwner] = useState('');
  const isOwner = myRole === 'proprietario';

  async function leave() {
    if (!window.confirm(`Sair de ${organization.name}? Você perde o acesso, mas mantém o seu saldo.`)) return;
    if (await run(() => removeMember(organization.id, meId))) onLeft(`Você saiu de ${organization.name}.`);
  }

  async function transfer() {
    const name = others.find((m) => m.user.id === newOwner)?.user.name;
    if (!window.confirm(`Tornar ${name} proprietário(a)? Você passará a ser administrador.`)) return;
    if (await run(() => transferOwnership(organization.id, newOwner), `${name} agora é o proprietário.`)) setNewOwner('');
  }

  async function deactivate() {
    if (!window.confirm(`Desativar ${organization.name}? Todos os vínculos serão encerrados e os membros avisados por e-mail. Cada um mantém o próprio saldo.`)) return;
    if (await run(() => deactivateOrganization(organization.id))) onLeft(`${organization.name} foi desativada.`);
  }

  return (
    <section className="org-card org-card-danger">
      <h3 className="org-card-title">{isOwner ? 'Propriedade' : 'Sair'}</h3>

      {!isOwner && (
        <>
          <p className="org-hint org-hint-top">Ao sair, você perde o acesso à organização. Seus créditos continuam com você.</p>
          <button type="button" className="org-btn-danger" onClick={leave}>Sair da organização</button>
        </>
      )}

      {isOwner && (
        <>
          <p className="org-hint org-hint-top">Para sair, primeiro transfira a propriedade para outro membro.</p>
          {others.length > 0 ? (
            <div className="org-actions org-actions-wrap">
              <select className="org-select" value={newOwner} onChange={(e) => setNewOwner(e.currentTarget.value)} aria-label="Novo proprietário">
                <option value="">Escolha o novo proprietário</option>
                {others.map((m) => <option key={m.user.id} value={m.user.id}>{m.user.name}</option>)}
              </select>
              <button type="button" className="org-btn-secondary" disabled={!newOwner} onClick={transfer}>Transferir propriedade</button>
            </div>
          ) : (
            <p className="org-hint">Não há outros membros ainda.</p>
          )}

          <hr className="org-divider" />
          <p className="org-hint org-hint-top">Desativar encerra todos os vínculos. O histórico é mantido.</p>
          <button type="button" className="org-btn-danger" onClick={deactivate}>Desativar organização</button>
        </>
      )}
    </section>
  );
}
