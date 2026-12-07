// Helpers for the organization screens (ADR-013/014).

export const ROLE_LABELS = {
  proprietario: 'Proprietário',
  administrador: 'Administrador',
  membro: 'Membro',
};

/** Roles that can be given by invitation or role change (the owner is only transferred). */
export const ASSIGNABLE_ROLES = ['administrador', 'membro'];

export const isManager = (role) => role === 'proprietario' || role === 'administrador';

/** Owner manages administrators and members; an administrator manages only members. */
export function canManage(myRole, targetRole) {
  if (myRole === 'proprietario') return targetRole !== 'proprietario';
  if (myRole === 'administrador') return targetRole === 'membro';
  return false;
}

/**
 * Mask while typing: "11222333000181" -> "11.222.333/0001-81".
 * Accepts the alphanumeric CNPJ (letters in the first 12 positions, since July 2026).
 */
export function maskCnpj(value) {
  const raw = String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 14);
  const parts = [raw.slice(0, 2), raw.slice(2, 5), raw.slice(5, 8), raw.slice(8, 12), raw.slice(12, 14)];
  let out = parts[0];
  if (parts[1]) out += `.${parts[1]}`;
  if (parts[2]) out += `.${parts[2]}`;
  if (parts[3]) out += `/${parts[3]}`;
  if (parts[4]) out += `-${parts[4]}`;
  return out;
}

export function newIdempotencyKey(prefix) {
  if (globalThis.crypto?.randomUUID) return `${prefix}-${crypto.randomUUID()}`;
  return `${prefix}-${Date.now()}-${Math.random().toString(36).slice(2, 12)}`;
}

export function formatDateTime(iso) {
  if (!iso) return '';
  return new Date(iso).toLocaleString('pt-BR', { dateStyle: 'short', timeStyle: 'short' });
}

export const credits = (n) => `${n} ${n === 1 ? 'crédito' : 'créditos'}`;

/** First validation message of a 422, or the general message. */
export const errorMessage = (e) => Object.values(e?.errors || {})[0]?.[0] || e?.message || 'Algo deu errado.';
