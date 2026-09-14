/**
 * Error codes produced by the client itself (no usable server envelope).
 * Server codes come from App\Support\Api\ApiErrorCode.
 */
export const CLIENT_ERROR_CODES = {
    network: 'client.network_error',
    unexpectedResponse: 'client.unexpected_response',
} as const;

export type FieldErrors = Record<string, string[]>;

export interface ApiErrorEnvelope {
    message: string;
    code: string;
    errors?: FieldErrors;
}

function isEnvelope(value: unknown): value is ApiErrorEnvelope {
    return (
        typeof value === 'object' &&
        value !== null &&
        typeof (value as { code?: unknown }).code === 'string' &&
        typeof (value as { message?: unknown }).message === 'string'
    );
}

/**
 * A failed API call. Branch on `code` (stable, language-independent);
 * show `message` (already localized by the server) or a client translation
 * when the server did not provide one.
 */
export class ApiError extends Error {
    readonly status: number;
    readonly code: string;
    readonly fieldErrors: FieldErrors;
    readonly reason: unknown;

    constructor(status: number, code: string, message: string, fieldErrors: FieldErrors = {}, reason?: unknown) {
        super(message);
        this.name = 'ApiError';
        this.status = status;
        this.code = code;
        this.fieldErrors = fieldErrors;
        this.reason = reason;
    }

    get isNetworkError(): boolean {
        return this.code === CLIENT_ERROR_CODES.network;
    }

    static fromResponse(status: number, payload: unknown): ApiError {
        if (isEnvelope(payload)) {
            return new ApiError(status, payload.code, payload.message, payload.errors ?? {});
        }

        return new ApiError(status, CLIENT_ERROR_CODES.unexpectedResponse, '');
    }

    static network(reason: unknown): ApiError {
        return new ApiError(0, CLIENT_ERROR_CODES.network, '', {}, reason);
    }
}
