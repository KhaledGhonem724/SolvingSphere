/** Calls the site for JSON, for the few things that do not change the page. Throws on any error answer. */
export async function api<T>(url: string, method: 'GET' | 'POST' | 'DELETE' = 'GET', body?: object): Promise<T> {
    const token = document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '';
    const response = await fetch(url, {
        method,
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            ...(method !== 'GET' && { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) }),
        },
        body: body && JSON.stringify(body),
    });
    if (!response.ok) throw new ApiError(response.status);

    return response.json();
}

export class ApiError extends Error {
    constructor(public status: number) {
        super(String(status));
    }
}
