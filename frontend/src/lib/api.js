import axios from 'axios';

// The API is versioned in the URL (see backend/routes/api_v1.php).
const BASE = `${import.meta.env.REACT_APP_BACKEND_URL || ''}/api/v1`;

export const getToken = () => localStorage.getItem('sam_token');
export const setToken = (token) => { localStorage.removeItem('sam_member_id'); if (token) localStorage.setItem('sam_token', token); else localStorage.removeItem('sam_token'); };

const http = axios.create({ baseURL: BASE, headers: { Accept: 'application/json' } });
http.interceptors.request.use((c) => { if (!c.url?.startsWith('/public/chat/') && getToken()) { c.headers.Authorization = `Bearer ${getToken()}`; const member = localStorage.getItem('sam_member_id'); if (member) c.headers['X-Member-ID'] = member; } return c; });

// The API answers every error as {"errors":[{"status":422,"message":"...","source":"field"}]}.
const parseErrors = (data = {}) => {
  const list = Array.isArray(data.errors) ? data.errors : [];
  const fields = {};
  list.forEach((x) => { if (x.source) (fields[x.source] ||= []).push(x.message); });
  return { message: list[0]?.message || data.message, fields };
};

const toError = (e, path) => {
  const status = e.response?.status;
  const { message, fields } = parseErrors(e.response?.data);

  const requestAuthorization = e.config?.headers?.Authorization;
  const requestToken = typeof requestAuthorization === 'string'
    ? requestAuthorization.replace(/^Bearer\s+/i, '')
    : null;

  if (
    status === 401 &&
    requestToken &&
    requestToken === getToken() &&
    path !== '/auth/login' &&
    !path.startsWith('/public/chat/')
  ) {
    setToken(null);
    window.location.href = '/login';
  }

  const err = new Error(
    message ||
      (status
        ? `Request failed (${status})`
        : 'Network error — please check your connection.')
  );

  err.status = status;
  err.fields = fields;

  return err;
};

// Normalize resources only at the presentation boundary. The HTTP API keeps SIRPJ's shape.
export function normalizePayload(value) {
  if (Array.isArray(value)) return value.map(normalizePayload);
  if (!value || typeof value !== 'object') return value;
  if (value.type && value.attributes) {
    return { id: value.id, ...normalizePayload(value.attributes),
      ...(value.includes ? { includes: normalizePayload(value.includes) } : {}) };
  }
  if ('data' in value && ('links' in value || 'meta' in value || Object.keys(value).length === 1)) {
    return normalizePayload(value.data);
  }
  return Object.fromEntries(Object.entries(value).map(([key, item]) => [key, normalizePayload(item)]));
}

// Existing lists are client-paginated; gather each server page without discarding records.
async function readResponse(config) {
  let response = await http.request(config);
  const first = response.data;
  if (config.method?.toUpperCase() !== 'GET' || !first?.meta || !Array.isArray(first.data)) return normalizePayload(first);
  const rows = [...first.data];
  for (let page = first.meta.current_page + 1; page <= first.meta.last_page; page += 1) {
    response = await http.request({ ...config, params: { ...config.params, page } });
    rows.push(...response.data.data);
  }
  return normalizePayload(rows);
}

export async function api(path, { method = 'GET', body } = {}) {
  try { return await readResponse({ url: path, method, data: body }); } catch (e) { throw toError(e, path); }
}

export async function apiForm(path, form) {
  try { return normalizePayload((await http.post(path, form)).data); } catch (e) { throw toError(e, path); }
}

export async function apiBlobUrl(path) {
  try { return URL.createObjectURL((await http.get(path, { responseType: 'blob' })).data); } catch (e) { throw toError(e, path); }
}

// POST a chat message and read the SSE stream; onEvent receives each parsed event.
export async function streamChat(path, text, onEvent, signal) {
  const token = path.startsWith('/public/chat/') ? null : getToken();
  const member = token ? localStorage.getItem('sam_member_id') : null;
  const res = await fetch(`${BASE}${path}`, {
    method: 'POST',
    headers: {
      Accept: 'text/event-stream',
      'Content-Type': 'application/json',
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(member ? { 'X-Member-ID': member } : {}),
    },
    body: JSON.stringify({ text }),
    signal,
  });
  if (!res.ok) {
    const data = await res.json().catch(() => ({}));
    throw new Error(parseErrors(data).message || `Chat failed (${res.status})`);
  }
  const reader = res.body.getReader();
  const decoder = new TextDecoder();
  let buf = '';
  for (;;) {
    const { value, done } = await reader.read();
    if (done) break;
    buf += decoder.decode(value, { stream: true });
    const parts = buf.split('\n\n');
    buf = parts.pop();
    for (const p of parts) {
      if (p.startsWith('data: ')) {
        try { onEvent(JSON.parse(p.slice(6))); } catch { /* partial frame */ }
      }
    }
  }
}

export const peso = (n) => `₱${Number(n || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
export const fmtDate = (d) => (d ? new Date(String(d).replace(' ', 'T')).toLocaleDateString('en-PH', { month: 'short', day: 'numeric', year: 'numeric' }) : '—');
