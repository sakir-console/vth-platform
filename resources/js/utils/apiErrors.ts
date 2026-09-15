import { ApiError, CLIENT_ERROR_CODES } from '@/api/errors';
import { FEATURE_KEYS } from '@/api/features';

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

/**
 * What a failed page load allows: a sign-in link for an ended session, a way
 * back to the account for missing or refused records (retrying cannot help),
 * and retry only for failures that may pass on their own.
 */
export type LoadFailure = 'signedOut' | 'notFound' | 'denied' | 'rejected' | 'recoverable';

export function loadFailureOf(error: unknown): LoadFailure {
    if (!(error instanceof ApiError)) {
        return 'recoverable';
    }

    if (error.status === 401 || error.status === 419) {
        return 'signedOut';
    }

    if (error.status === 404) {
        return 'notFound';
    }

    if (error.status === 403) {
        return 'denied';
    }

    if (
        error.status === 0 ||
        error.status === 408 ||
        error.status === 429 ||
        error.status >= 500 ||
        error.code === CLIENT_ERROR_CODES.unexpectedResponse
    ) {
        return 'recoverable';
    }

    return 'rejected';
}

/** The message for a failed page load, with specific wording for refusals the page can explain. */
export function loadFailureMessage(error: unknown, t: Translate): string {
    if (error instanceof ApiError) {
        if (error.status === 401 || error.status === 419) {
            return t('panel.errors.signedOut');
        }

        if (error.code === 'institute.feature_disabled') {
            const feature = error.details.feature;

            return typeof feature === 'string' && (FEATURE_KEYS as readonly string[]).includes(feature)
                ? t('features.paused.staff', { feature: t(`features.names.${feature}`) })
                : t('panel.errors.featureDisabled');
        }

        if (error.code === 'institute.membership_inactive') {
            return t('panel.errors.membershipInactive');
        }
    }

    return errorMessageOf(error, t);
}
