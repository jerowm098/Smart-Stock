/**
 * Tiny fetch wrapper for the Laravel API.
 *
 * - `credentials: 'include'` so the Laravel session cookie travels with every
 *   request (same-origin thanks to the Vite proxy).
 * - Laravel's web routes verify CSRF, so every non-GET request resends the
 *   XSRF-TOKEN cookie as an X-XSRF-TOKEN header (Laravel decrypts it).
 * - `Accept: application/json` makes the auth middleware answer 401 JSON
 *   instead of redirecting to an HTML login page.
 */

const BASE = import.meta.env.VITE_API_BASE || '';

function readCookie(name) {
    const match = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]+)'));
    return match ? decodeURIComponent(match[1]) : null;
}

/** Make sure a CSRF cookie exists before the first state-changing request. */
async function ensureCsrfCookie() {
    if (readCookie('XSRF-TOKEN')) {
        return;
    }

    await fetch(`${BASE}/api/auth/user`, {
        credentials: 'include',
        headers: { Accept: 'application/json' },
    });
}

export async function api(path, { method = 'GET', body, headers = {}, signal } = {}) {
    if (method !== 'GET' && method !== 'HEAD') {
        await ensureCsrfCookie();
    }

    const finalHeaders = { Accept: 'application/json', ...headers };
    const token = readCookie('XSRF-TOKEN');

    if (token) {
        finalHeaders['X-XSRF-TOKEN'] = token;
    }

    const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;

    if (body !== undefined && !isFormData) {
        finalHeaders['Content-Type'] = 'application/json';
    }

    const response = await fetch(`${BASE}${path}`, {
        method,
        credentials: 'include',
        headers: finalHeaders,
        body: body === undefined ? undefined : isFormData ? body : JSON.stringify(body),
        signal,
    });

    const data = await response.json().catch(() => null);

    if (!response.ok) {
        const error = new Error(data?.message || `Request failed (${response.status})`);
        error.status = response.status;
        error.errors = data?.errors ?? null;
        error.payload = data;
        throw error;
    }

    return data;
}

/** Landing page for each role after signing in.
 *
 * The Admin lands on Overview (/dashboard) — the first sidebar tab and the
 * app's landing page. The Cashier lands on POS, their only surface.
 */
export function homeFor(user) {
    return user?.role === 'admin' ? '/dashboard' : '/pos';
}

/* --------------------------------------------------------------------------
 * Convenience helpers
 * -------------------------------------------------------------------------- */

function withQuery(path, params = {}) {
    const query = new URLSearchParams();

    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== null && value !== '') {
            query.append(key, value);
        }
    }

    const qs = query.toString();

    return qs ? `${path}?${qs}` : path;
}

export const get = (path, params) => api(withQuery(path, params));
export const post = (path, body) => api(path, { method: 'POST', body });
export const put = (path, body) => api(path, { method: 'PUT', body });
export const del = (path) => api(path, { method: 'DELETE' });

/**
 * Trigger a backend-generated file download (CSV export, backup file).
 * The session cookie rides along because the SPA shares the backend origin
 * through the Vite proxy.
 */
export function downloadFile(path, params = {}) {
    const link = document.createElement('a');
    link.href = `${BASE}${withQuery(path, params)}`;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
}

/**
 * Async variant of downloadFile: fetches the file with the session cookie,
 * surfaces HTTP errors as thrown Error objects (same shape as `api()`), then
 * triggers the browser download from a Blob once the body has arrived.
 * Resolves with the filename so callers can confirm the export in a toast.
 */
export async function exportFile(path, params = {}, fallbackName = 'export.csv') {
    const response = await fetch(`${BASE}${withQuery(path, params)}`, {
        method: 'GET',
        credentials: 'include',
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        const data = await response.json().catch(() => null);
        const error = new Error(data?.message || `Export failed (${response.status})`);
        error.status = response.status;
        error.errors = data?.errors ?? null;
        throw error;
    }

    const blob = await response.blob();
    const disposition = response.headers.get('Content-Disposition') ?? '';
    const utf8Match = disposition.match(/filename\*\s*=\s*UTF-8''([^;\r\n]+)/i);
    const plainMatch = disposition.match(/filename\s*=\s*(?:"([^"]+)"|([^;\r\n]+))/i);
    const rawName = utf8Match
        ? decodeURIComponent(utf8Match[1].trim())
        : (plainMatch?.[1] ?? plainMatch?.[2] ?? '').trim();
    const filename = rawName || fallbackName;

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    link.rel = 'noopener';
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(url);

    return filename;
}

/** Flatten a Laravel validation error payload into displayable lines. */
export function validationMessages(error) {
    if (!error?.errors) {
        return [];
    }

    return Object.values(error.errors).flat();
}

