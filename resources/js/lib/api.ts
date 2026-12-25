/** Calls the site for JSON, for the few things that do not change the page. Throws on any error answer. */
export async function api<T>(url: string, method: 'GET' | 'POST' | 'PUT' | 'DELETE' = 'GET', body?: object, signal?: AbortSignal): Promise<T> {
    const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    const response = await fetch(url, {
        method,
        signal,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(method !== 'GET' && { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) }),
        },
        body: body && JSON.stringify(body),
    });
    if (!response.ok) throw new ApiError(response.status, (await response.json().catch(() => null))?.message);

    return response.json();
}

export class ApiError extends Error {
    constructor(
        public status: number,
        message?: string,
    ) {
        super(message || String(status));
    }
}

/** What to tell the user, in English: the texts of t(). Only our own 422 answers are written for people. */
export function reasonOf(error: unknown): string {
    const status = error instanceof ApiError ? error.status : 0;
    if (status === 422) return (error as ApiError).message;
    if (status === 429) return 'Too many at once. Wait a minute, then go on.';
    if (status === 401 || status === 419) return 'You were logged out. Reload the page and log in again.';

    return 'This did not work. Check your connection and try again.';
}
