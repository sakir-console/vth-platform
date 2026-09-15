import { ApiError } from './errors';

export type HttpMethod = 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';

export type QueryValue = string | number | boolean | null | undefined;

export interface RequestOptions {
    query?: Record<string, QueryValue>;
    body?: unknown;
    headers?: Record<string, string>;
    signal?: AbortSignal;
}

export interface DataResponse<T> {
    data: T;
}

export interface ApiClientOptions {
    /** Base path of the versioned API, e.g. "/api/v1". */
    baseUrl: string;
    /** Current display language, sent as Accept-Language. */
    getLocale: () => string;
    /** Path of Sanctum's CSRF cookie endpoint. */
    csrfCookieUrl?: string;
    fetch?: typeof fetch;
    cookieSource?: Pick<Document, 'cookie'>;
}

const XSRF_COOKIE = 'XSRF-TOKEN';

export function readCookie(source: Pick<Document, 'cookie'>, name: string): string | null {
    for (const part of source.cookie.split(';')) {
        const separator = part.indexOf('=');
        const key = (separator === -1 ? part : part.slice(0, separator)).trim();

        if (key === name) {
            return decodeURIComponent(part.slice(separator + 1).trim());
        }
    }

    return null;
}

function buildUrl(baseUrl: string, path: string, query?: Record<string, QueryValue>): string {
    const url = `${baseUrl.replace(/\/+$/, '')}/${path.replace(/^\/+/, '')}`;
    const params = new URLSearchParams();

    for (const [key, value] of Object.entries(query ?? {})) {
        if (value !== undefined && value !== null) {
            params.append(key, String(value));
        }
    }

    const search = params.toString();

    return search ? `${url}?${search}` : url;
}

async function readJson(response: Response): Promise<unknown> {
    const text = await response.text();

    if (text === '') {
        return null;
    }

    try {
        return JSON.parse(text) as unknown;
    } catch {
        return null;
    }
}

function isAbort(error: unknown): boolean {
    return error instanceof DOMException && error.name === 'AbortError';
}

/**
 * The single HTTP entry point for the web client. Uses same-origin cookies
 * (Sanctum SPA authentication), never stores tokens, sends the XSRF token on
 * state-changing requests and normalises failures into ApiError.
 */
export function createApiClient(options: ApiClientOptions) {
    const send = options.fetch ?? ((input: RequestInfo | URL, init?: RequestInit) => globalThis.fetch(input, init));
    const cookies = () => options.cookieSource ?? document;

    async function request<T>(method: HttpMethod, path: string, init: RequestOptions = {}): Promise<T> {
        const headers: Record<string, string> = {
            Accept: 'application/json',
            'Accept-Language': options.getLocale(),
            'X-Requested-With': 'XMLHttpRequest',
            ...init.headers,
        };

        let body: string | FormData | undefined;

        if (init.body instanceof FormData) {
            // The browser sets the multipart boundary itself.
            body = init.body;
        } else if (init.body !== undefined) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(init.body);
        }

        if (method !== 'GET') {
            const token = readCookie(cookies(), XSRF_COOKIE);

            if (token !== null) {
                headers['X-XSRF-TOKEN'] = token;
            }
        }

        let response: Response;

        try {
            response = await send(buildUrl(options.baseUrl, path, init.query), {
                method,
                headers,
                body,
                credentials: 'same-origin',
                signal: init.signal,
            });
        } catch (error) {
            if (isAbort(error)) {
                throw error;
            }

            throw ApiError.network(error);
        }

        const payload = await readJson(response);

        if (!response.ok) {
            throw ApiError.fromResponse(response.status, payload);
        }

        return payload as T;
    }

    return {
        request,
        get: <T>(path: string, init?: Omit<RequestOptions, 'body'>) => request<T>('GET', path, init),
        post: <T>(path: string, init?: RequestOptions) => request<T>('POST', path, init),
        put: <T>(path: string, init?: RequestOptions) => request<T>('PUT', path, init),
        patch: <T>(path: string, init?: RequestOptions) => request<T>('PATCH', path, init),
        delete: <T>(path: string, init?: RequestOptions) => request<T>('DELETE', path, init),

        /** Obtain Sanctum's XSRF-TOKEN cookie before the first stateful request. */
        async ensureCsrfCookie(signal?: AbortSignal): Promise<void> {
            let response: Response;

            try {
                response = await send(options.csrfCookieUrl ?? '/sanctum/csrf-cookie', {
                    method: 'GET',
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal,
                });
            } catch (error) {
                if (isAbort(error)) {
                    throw error;
                }

                throw ApiError.network(error);
            }

            if (!response.ok) {
                throw ApiError.fromResponse(response.status, await readJson(response));
            }
        },
    };
}

export type ApiClient = ReturnType<typeof createApiClient>;
