import { defineStore } from 'pinia';
import { computed, ref, watch } from 'vue';

import { api, ApiError } from '@/api';
import {
    type AuthApi,
    createAuthApi,
    type LoginMode,
    type Me,
    type MeContext,
    type PasswordChangeInput,
} from '@/api/auth';
import type { FeatureKey } from '@/api/features';
import { isSupportedLocale } from '@/i18n';

import { useLocaleStore } from './locale';

export type AuthStatus = 'unknown' | 'guest' | 'authenticated';

/**
 * Why a page was refused, shown once on the account page. Only these codes
 * exist; nothing is taken from the address bar.
 */
export type AccessDenial =
    | { reason: 'feature_disabled'; feature: FeatureKey | null }
    | { reason: 'membership_inactive' | 'permission_denied' | 'unknown' };

let authApi: AuthApi = createAuthApi(api);

/** Tests may replace the API used by the store. */
export function setAuthApi(replacement: AuthApi): void {
    authApi = replacement;
}

/**
 * The signed-in account, read from GET /api/v1/me. The account is only ever
 * learned from the server: nothing about roles or access is inferred from the
 * sign-in form, and no token is kept in the browser.
 */
export const useAuthStore = defineStore('auth', () => {
    const localeStore = useLocaleStore();

    const user = ref<Me | null>(null);
    const status = ref<AuthStatus>('unknown');
    const notice = ref<'passwordChanged' | null>(null);
    const accessDenial = ref<AccessDenial | null>(null);
    let pending: Promise<void> | null = null;

    const mustChangePassword = computed(() => user.value?.account.must_change_password ?? false);
    const needsAccountSetup = computed(() => user.value !== null && user.value.contexts.length === 0);

    /** Contexts the server reports as usable. Navigation hints only; the API authorises every request. */
    const hasPlatformContext = computed(() =>
        (user.value?.contexts ?? []).some((context) => context.type === 'platform'),
    );
    /** The Guardian role. It never grants a child: each child needs a verified link, checked by the API. */
    const hasGuardianContext = computed(() =>
        (user.value?.contexts ?? []).some((context) => context.type === 'guardian'),
    );
    const instituteContexts = computed(() =>
        (user.value?.contexts ?? []).filter(
            (context): context is Extract<MeContext, { type: 'institute' }> => context.type === 'institute',
        ),
    );

    /** Platform permission keys from /me. Navigation hints only; the API authorises every request. */
    const platformPermissions = computed<string[]>(() =>
        (user.value?.permissions ?? [])
            .filter((permissions) => permissions.scope === 'platform')
            .flatMap((permissions) => permissions.keys),
    );

    /** Whether a platform context holds any of the given permissions. */
    function hasPlatformPermission(key: string | string[]): boolean {
        const wanted = Array.isArray(key) ? key : [key];

        return hasPlatformContext.value && wanted.some((candidate) => platformPermissions.value.includes(candidate));
    }

    function hasInstituteContext(instituteId: string): boolean {
        return instituteContexts.value.some(
            (context) => context.institute_id.toLowerCase() === instituteId.toLowerCase(),
        );
    }

    /** Permission keys the server reports for a usable institute context. Navigation hints only. */
    function hasInstitutePermission(instituteId: string, permission: string): boolean {
        const entry = (user.value?.permissions ?? []).find(
            (permissions) =>
                permissions.scope === 'institute' &&
                (permissions.institute_id ?? '').toLowerCase() === instituteId.toLowerCase(),
        );

        return hasInstituteContext(instituteId) && (entry?.keys ?? []).includes(permission);
    }

    function denyAccess(denial: AccessDenial): void {
        accessDenial.value = denial;
    }

    /** Notices belong to the moment they were raised; the account page clears them when it is left. */
    function clearNotices(): void {
        notice.value = null;
        accessDenial.value = null;
    }

    function setUser(me: Me | null): void {
        user.value = me;
        status.value = me === null ? 'guest' : 'authenticated';

        if (me === null) {
            clearNotices();
        }

        if (me !== null && isSupportedLocale(me.locale) && localeStore.locale !== me.locale) {
            localeStore.setLocale(me.locale);
        }
    }

    function isSignedOut(error: unknown): boolean {
        return error instanceof ApiError && (error.status === 401 || error.status === 403 || error.status === 419);
    }

    /** Learn whether a session exists. Network failures leave the status unknown and are rethrown. */
    function bootstrap(force = false): Promise<void> {
        if (!force && status.value !== 'unknown') {
            return Promise.resolve();
        }

        pending ??= authApi
            .me()
            .then(setUser)
            .catch((error: unknown) => {
                if (!isSignedOut(error)) {
                    throw error;
                }

                setUser(null);
            })
            .finally(() => {
                pending = null;
            });

        return pending;
    }

    async function login(identifier: string, password: string, mode: LoginMode): Promise<Me> {
        await authApi.startSession(identifier, password, mode);

        const me = await authApi.me();
        setUser(me);

        return me;
    }

    async function logout(): Promise<void> {
        try {
            await authApi.endSession();
        } catch (error) {
            if (!isSignedOut(error)) {
                throw error;
            }
        } finally {
            setUser(null);
        }
    }

    async function changePassword(input: PasswordChangeInput): Promise<void> {
        setUser(await authApi.changePassword(input));
        notice.value = 'passwordChanged';
    }

    function handleUnauthenticated(): void {
        setUser(null);
    }

    // Signed-in language changes are saved to the account.
    watch(
        () => localeStore.locale,
        (locale) => {
            if (status.value !== 'authenticated' || user.value === null || user.value.locale === locale) {
                return;
            }

            authApi
                .updatePreferences({ locale })
                .then((me) => {
                    user.value = me;
                })
                .catch(() => {
                    // The interface language still changes; the account keeps its previous preference.
                });
        },
    );

    return {
        user,
        status,
        notice,
        accessDenial,
        mustChangePassword,
        needsAccountSetup,
        hasPlatformContext,
        platformPermissions,
        hasPlatformPermission,
        hasGuardianContext,
        instituteContexts,
        hasInstituteContext,
        hasInstitutePermission,
        bootstrap,
        login,
        logout,
        changePassword,
        handleUnauthenticated,
        denyAccess,
        clearNotices,
    };
});
