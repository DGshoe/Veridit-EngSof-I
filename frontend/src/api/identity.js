// Identity Service endpoints (backend: Veridit Identity, /api/v1).
// Full contract: <API>/api/documentation (Swagger).
import { authRequest, request, tokenStore } from './client';

/** REQ01 — creates the account (does NOT log in). Returns the user. */
export async function register(payload) {
  const res = await request('POST', '/auth/register', payload);
  return res.data;
}

/** REQ03 — stores the access token and returns the user. */
export async function login(email, password) {
  const res = await request('POST', '/auth/login', { email, password });
  tokenStore.set(res.data.access_token);
  return res.data.user;
}

/** REQ04 — invalidates the token on the server and forgets it locally. */
export async function logout() {
  try {
    if (tokenStore.get()) await authRequest('POST', '/auth/logout');
  } finally {
    tokenStore.clear();
  }
}

/** Logged-in user (masked CPF). */
export async function me() {
  const res = await authRequest('GET', '/me');
  return res.data;
}

/** REQ02 — always answers with the same message (does not reveal accounts). */
export async function forgotPassword(email) {
  const res = await request('POST', '/auth/forgot-password', { email });
  return res.message;
}

/** REQ02 — new password using the token from the e-mail link. */
export async function resetPassword({ token, email, password, password_confirmation }) {
  const res = await request('POST', '/auth/reset-password', { token, email, password, password_confirmation });
  return res.message;
}

export const hasToken = () => Boolean(tokenStore.get());

// ---- ADR-013 — organizations, members and invitations ----------------------

const org = (id) => `/organizations/${encodeURIComponent(id)}`;

/** Active organizations of the logged user: [{ id, name, cnpj, status, my_role, members_count }] */
export async function listOrganizations() {
  return (await authRequest('GET', '/organizations')).data;
}

/** Creates the organization; the creator becomes its owner. cnpj: masked or not. */
export async function createOrganization({ name, cnpj }) {
  return (await authRequest('POST', '/organizations', { name, cnpj })).data;
}

export async function getOrganization(id) {
  return (await authRequest('GET', org(id))).data;
}

/** Owner or administrator: { name?, cnpj? } */
export async function updateOrganization(id, changes) {
  return (await authRequest('PATCH', org(id), changes)).data;
}

/** Owner only: the organization is deactivated (never deleted). */
export async function deactivateOrganization(id) {
  await authRequest('DELETE', org(id));
}

/** Owner only: the chosen member becomes owner; the current owner becomes administrator. */
export async function transferOwnership(id, userId) {
  return (await authRequest('POST', `${org(id)}/transfer-ownership`, { user_id: userId })).data;
}

/** [{ user: { id, name, email }, role, joined_at }] (other members' e-mails come masked) */
export async function listMembers(id) {
  return (await authRequest('GET', `${org(id)}/members`)).data;
}

/** Owner only: role = administrador | membro */
export async function changeMemberRole(id, userId, role) {
  return (await authRequest('PATCH', `${org(id)}/members/${encodeURIComponent(userId)}`, { role })).data;
}

/** Removes a member, or leaves the organization when userId is the logged user. */
export async function removeMember(id, userId) {
  await authRequest('DELETE', `${org(id)}/members/${encodeURIComponent(userId)}`);
}

/** Owner or administrator: pending invitations of the organization. */
export async function listInvitations(id) {
  return (await authRequest('GET', `${org(id)}/invitations`)).data;
}

/** Invites a registered user by e-mail (role = administrador | membro). */
export async function inviteMember(id, { email, role }) {
  const res = await authRequest('POST', `${org(id)}/invitations`, { email, role });
  return { invitation: res.data, message: res.message };
}

export async function cancelInvitation(id, invitationId) {
  await authRequest('DELETE', `${org(id)}/invitations/${encodeURIComponent(invitationId)}`);
}

/** Pending invitations received by the logged user. */
export async function myInvitations() {
  return (await authRequest('GET', '/me/invitations')).data;
}

/** Returns { organization, membership }. */
export async function acceptInvitation(invitationId) {
  return (await authRequest('POST', `/invitations/${encodeURIComponent(invitationId)}/accept`)).data;
}

export async function declineInvitation(invitationId) {
  await authRequest('POST', `/invitations/${encodeURIComponent(invitationId)}/decline`);
}
