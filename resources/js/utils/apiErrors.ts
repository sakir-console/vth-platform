import { ApiError, CLIENT_ERROR_CODES } from '@/api/errors';

type Translate = (key: string, values?: Record<string, unknown>) => string;

/** First message per field from a validation error; empty for other errors. */
export function fieldErrorsOf(error: unknown): Record<string, string> {
    if (!(error instanceof ApiError) || error.code !== 'validation.failed') {
        return {};
    }

    return Object.fromEntries(
        Object.entries(error.fieldErrors)
            .filter(([, messages]) => messages.length > 0)
            .map(([field, messages]) => [field, messages[0] ?? '']),
    );
}

/**
 * A form-level message. Clients branch on stable codes; the server's localized
 * message is used for domain refusals that have no client wording.
 */
export function errorMessageOf(error: unknown, t: Translate): string {
    if (!(error instanceof ApiError)) {
        return t('errors.unexpected');
    }

    switch (error.code) {
        case CLIENT_ERROR_CODES.network:
            return t('errors.network');
        case 'validation.failed':
            return t('panel.errors.validation');
        case 'resource.not_found':
            return t('panel.errors.notFound');
        case 'auth.forbidden':
            return t('panel.errors.forbidden');
        case 'resource.conflict':
            return t('panel.errors.conflict');
        case 'http.rate_limited':
            return t('panel.errors.rateLimited');
        default:
            return error.message || t('errors.unexpected');
    }
}

export function isNotFound(error: unknown): boolean {
    return error instanceof ApiError && (error.status === 404 || error.status === 403);
}
