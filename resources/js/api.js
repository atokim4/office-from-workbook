import { reactive } from 'vue';

export const session = reactive({ user: null, ready: false, note: '' });

/** An answer other than "fine". `fields` holds one message per field when the form was wrong. */
export class ApiError extends Error {
    constructor(status, message, fields = {}) {
        super(message);
        this.status = status;
        this.fields = fields;
    }
}

const token = () => decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '');

export async function api(method, path, body) {
    const isFile = body instanceof FormData;
    let response;
    try {
        response = await fetch(`/api/${path}`, {
            method,
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': token(), ...(body && !isFile ? { 'Content-Type': 'application/json' } : {}) },
            body: isFile ? body : body && JSON.stringify(body),
        });
    } catch {
        throw new ApiError(0, 'No connection. Nothing was saved; try again when you are back online.');
    }
    if (response.status === 204) return null;
    const data = await response.json().catch(() => ({}));
    if (response.ok) return data;
    if (data.gone) session.note = data.message;
    if (response.status === 401 && path !== 'session') session.user = null;
    const says = { 401: 'You are signed out. Sign in again.', 413: 'The file is too large.', 419: 'This page was open too long. Reload it and try again.', 500: 'The app made a mistake. Nothing was saved.' };
    const fields = Object.fromEntries(Object.entries(data.errors ?? {}).map(([k, v]) => [k, v[0]]));
    throw new ApiError(response.status, (data.gone ? data.message : says[response.status]) ?? data.message ?? 'That didn\'t work.', fields);
}

export const get = (path, query = {}) => {
    const q = new URLSearchParams(Object.entries(query).filter(([, v]) => v !== '' && v != null)).toString();
    return api('GET', path + (q ? `?${q}` : ''));
};
