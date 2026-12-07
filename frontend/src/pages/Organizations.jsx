import { useCallback, useEffect, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import { Header } from '../share/Header';
import { Footer } from '../share/Footer';
import { PageLayout } from '../share/PageLayout';
import { Alert, FormField } from '../share/FormField';
import {
  acceptInvitation, createOrganization, declineInvitation, listOrganizations, myInvitations,
} from '../api/identity';
import { errorMessage, formatDateTime, maskCnpj, ROLE_LABELS } from '../share/organization';
import './Organizations.css';

/**
 * ADR-013 — organizations of the logged user: list, creation (name + CNPJ)
 * and invitations received (accept / decline).
 */
export function Organizations() {
  const navigate = useNavigate();
  const location = useLocation();
  const [organizations, setOrganizations] = useState(null);
  const [invitations, setInvitations] = useState(null);
  const [loadError, setLoadError] = useState('');

  const [showForm, setShowForm] = useState(false);
  const [form, setForm] = useState({ name: '', cnpj: '' });
  const [errors, setErrors] = useState({});
  const [formError, setFormError] = useState('');
  const [saving, setSaving] = useState(false);

  const [busyInvitation, setBusyInvitation] = useState(null);
  const [notice, setNotice] = useState(location.state?.notice || '');

  const load = useCallback(() => {
    setLoadError('');
    listOrganizations().then(setOrganizations).catch((e) => { setOrganizations([]); setLoadError(e.message); });
    myInvitations().then(setInvitations).catch(() => setInvitations([]));
  }, []);

  useEffect(load, [load]);

  async function handleCreate(event) {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    setErrors({});
    setFormError('');
    try {
      const created = await createOrganization(form);
      navigate(`/organizacoes/${created.id}`, { state: { notice: 'Organização criada. Agora convide os membros.' } });
    } catch (e) {
      setErrors(e.errors || {});
      setFormError(e.status === 422 ? '' : e.message);
      setSaving(false);
    }
  }

  async function respond(invitation, accept) {
    setBusyInvitation(invitation.id);
    setNotice('');
    try {
      if (accept) {
        const { organization } = await acceptInvitation(invitation.id);
        navigate(`/organizacoes/${organization.id}`, { state: { notice: `Você entrou em ${organization.name}.` } });
        return;
      }
      await declineInvitation(invitation.id);
      setNotice(`Convite de ${invitation.organization.name} recusado.`);
      load();
    } catch (e) {
      setNotice(errorMessage(e));
      load();
    } finally {
      setBusyInvitation(null);
    }
  }

  return (
    <div className="org-layout">
      <Header />

      <PageLayout
        tag="ORGANIZAÇÕES"
        title="Minhas organizações"
        description="Escritórios e equipes de que você faz parte. Membros de uma mesma organização podem compartilhar créditos."
        action={!showForm && (
          <button type="button" className="org-btn-primary" onClick={() => setShowForm(true)}>Nova organização</button>
        )}
      >
        <div className="org-stack">
          {notice && <Alert type="success">{notice}</Alert>}

          {invitations?.length > 0 && (
            <section className="org-card org-card-highlight">
              <h3 className="org-card-title">Convites recebidos</h3>
              <ul className="org-list">
                {invitations.map((inv) => (
                  <li key={inv.id} className="org-list-item">
                    <div className="org-list-text">
                      <strong>{inv.organization.name}</strong>
                      <span>
                        {inv.invited_by.name} convidou você como <b>{ROLE_LABELS[inv.role]}</b> · expira em {formatDateTime(inv.expires_at)}
                      </span>
                    </div>
                    <div className="org-actions">
                      <button type="button" className="org-btn-primary" disabled={busyInvitation === inv.id} onClick={() => respond(inv, true)}>
                        Aceitar
                      </button>
                      <button type="button" className="org-btn-secondary" disabled={busyInvitation === inv.id} onClick={() => respond(inv, false)}>
                        Recusar
                      </button>
                    </div>
                  </li>
                ))}
              </ul>
            </section>
          )}

          {showForm && (
            <section className="org-card">
              <h3 className="org-card-title">Nova organização</h3>
              <form className="org-form" onSubmit={handleCreate} noValidate>
                {formError && <Alert>{formError}</Alert>}
                <div className="org-form-grid">
                  <FormField
                    label="Nome" name="name" value={form.name} errors={errors} maxLength={150} required
                    placeholder="Souza & Lima Advogados"
                    onInput={(e) => setForm({ ...form, name: e.currentTarget.value })}
                  />
                  <FormField
                    label="CNPJ" name="cnpj" value={form.cnpj} errors={errors} required inputMode="text" autoComplete="off"
                    placeholder="00.000.000/0000-00" hint="Numérico ou alfanumérico. Cada CNPJ só pode ter uma organização."
                    onInput={(e) => setForm({ ...form, cnpj: maskCnpj(e.currentTarget.value) })}
                  />
                </div>
                <p className="org-hint">Você será o proprietário e poderá convidar outros usuários do Veridit.</p>
                <div className="org-actions">
                  <button type="submit" className="org-btn-primary" disabled={saving}>{saving ? 'Criando…' : 'Criar organização'}</button>
                  <button type="button" className="org-btn-secondary" onClick={() => { setShowForm(false); setErrors({}); setFormError(''); }}>
                    Cancelar
                  </button>
                </div>
              </form>
            </section>
          )}

          <section className="org-card">
            <h3 className="org-card-title">Organizações</h3>
            {loadError && <Alert>{loadError}</Alert>}
            {organizations === null && <p className="org-hint">Carregando…</p>}
            {organizations?.length === 0 && !loadError && (
              <p className="org-hint">Você ainda não faz parte de nenhuma organização. Crie uma ou aceite um convite.</p>
            )}
            {organizations?.length > 0 && (
              <ul className="org-list">
                {organizations.map((o) => (
                  <li key={o.id}>
                    <Link to={`/organizacoes/${o.id}`} className="org-list-item org-list-link">
                      <div className="org-list-text">
                        <strong>{o.name}</strong>
                        <span>CNPJ {o.cnpj || 'não informado'} · {o.members_count} {o.members_count === 1 ? 'membro' : 'membros'}</span>
                      </div>
                      <span className={`org-badge org-badge-${o.my_role}`}>{ROLE_LABELS[o.my_role]}</span>
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </section>
        </div>
      </PageLayout>

      <Footer />
    </div>
  );
}
