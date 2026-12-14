// Commerce Service endpoints (backend: Veridit Commerce, /api/v1).
// Full contract: http://localhost:8001/api/documentation (Swagger).
import { authRequest, COMMERCE_URL, request } from './client';

const commerce = { base: COMMERCE_URL };

/** Fired whenever the balance may have changed (e.g. a purchase was confirmed). */
export const WALLET_CHANGED_EVENT = 'veridit:wallet-changed';
export const notifyWalletChanged = () => window.dispatchEvent(new Event(WALLET_CHANGED_EVENT));

/** D2 catalog: [{ code, name, credits, price_cents, price, price_per_credit }] */
export async function listPackages() {
  const res = await request('GET', '/packages', undefined, commerce);
  return res.data;
}

/** Payment methods enabled in this environment: [{ code, name, description }] */
export async function listPaymentMethods() {
  const res = await request('GET', '/payment-methods', undefined, commerce);
  return res.data;
}

/** Credits charged per capture type: { imagem: 1, video: 2 } */
export async function getCaptureCosts() {
  const res = await request('GET', '/credits/costs', undefined, commerce);
  return res.data;
}

/** Logged user's credits. */
export async function getBalance() {
  const res = await authRequest('GET', '/wallet', undefined, commerce);
  return res.data.balance;
}

/**
 * REQ05 — creates the order and opens the charge (PIX QR Code, Mercado Pago link...).
 * idempotencyKey: same key = same order (protects against double click / retry).
 */
export async function createOrder({ packageCode, paymentMethod, idempotencyKey }) {
  const res = await authRequest('POST', '/orders', { package: packageCode, payment_method: paymentMethod }, {
    ...commerce,
    headers: { 'Idempotency-Key': idempotencyKey },
  });
  return res.data;
}

/** Order with its payment data and current status (pendente | pago | falhou). */
export async function getOrder(id) {
  const res = await authRequest('GET', `/orders/${encodeURIComponent(id)}`, undefined, commerce);
  return res.data;
}

/**
 * ADR-014 — sends credits from the logged user's wallet to another active member of the
 * same organization. Same idempotencyKey = same transfer (no double sending on retry).
 * Returns { transfer, balance }.
 */
export async function transferCredits({ organizationId, recipientUserId, amount, idempotencyKey }) {
  const res = await authRequest('POST', '/wallet/transfers', {
    organization_id: organizationId, recipient_user_id: recipientUserId, amount,
  }, { ...commerce, headers: { 'Idempotency-Key': idempotencyKey } });
  return res.data;
}

/** Transfers sent and received by the logged user (newest first). filters: { organizationId, direction, page } */
export async function listTransfers({ organizationId, direction, page = 1 } = {}) {
  const query = new URLSearchParams({ page: String(page), per_page: '20' });
  if (organizationId) query.set('organization_id', organizationId);
  if (direction) query.set('direction', direction);
  return authRequest('GET', `/wallet/transfers?${query}`, undefined, commerce); // { data, meta }
}

/** Test environments only: simulate the provider's answer (aprovado | recusado). */
export async function simulatePayment(id, outcome) {
  const res = await authRequest('POST', `/orders/${encodeURIComponent(id)}/simulate`, { outcome }, commerce);
  return res.data;
}
