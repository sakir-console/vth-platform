<script setup lang="ts">
/**
 * Where a signed-in account lands. Workspaces (Global Admin, institutes) and
 * applicant links come from GET /api/v1/me; an account without any context
 * sees a truthful "account setup required" state instead of a dashboard.
 */
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, type RouteLocationRaw, RouterLink, useRoute, useRouter } from 'vue-router';

import AuthAlert from '@/components/auth/AuthAlert.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { offersGuardianPanel } from '@/utils/guardians';
import { localizedName } from '@/utils/institutes';
import { signInRouteFor } from '@/utils/signIn';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

/** Why the last page was refused; only the store's allow-listed reasons exist. */
const denialMessage = computed(() => {
    const denial = auth.accessDenial;

    if (denial === null) {
        return '';
    }

    if (denial.reason === 'feature_disabled') {
        return denial.feature
            ? t('auth.account.denied.featureDisabledNamed', { feature: t(`features.names.${denial.feature}`) })
            : t('auth.account.denied.featureDisabled');
    }

    return t(
        {
            membership_inactive: 'auth.account.denied.membershipInactive',
            permission_denied: 'auth.account.denied.permissionDenied',
            unknown: 'auth.account.denied.unknown',
        }[denial.reason],
    );
});

onBeforeRouteLeave(() => {
    auth.clearNotices();
});

const busy = ref(false);
const failed = ref(false);

const greeting = computed(() =>
    auth.user?.display_name
        ? t('auth.account.greeting', { name: auth.user.display_name })
        : t('auth.account.greetingNoName'),
);

const noticeMessage = computed(() => (auth.notice === 'passwordChanged' ? t('auth.account.passwordChanged') : ''));

const links = computed<{ to: RouteLocationRaw; label: string }[]>(() => {
    const applicant = auth.user?.applicant;
    const instructorApplicant = auth.user?.instructor_applicant;

    return [
        // /admin opens the first platform page the account may use; content staff see their own label.
        ...(auth.hasPlatformContext
            ? [
                  {
                      to: { name: 'admin' },
                      label: auth.hasPlatformPermission('platform.institute_applications.view')
                          ? t('auth.account.links.platform')
                          : t('auth.account.links.content'),
                  },
              ]
            : []),
        ...auth.instituteContexts.flatMap((context) => {
            const name = localizedName(locale.value, context.institute_name, context.institute_name_en);
            const params = { instituteId: context.institute_id };
            const roles = context.roles ?? ['institute_admin'];

            return [
                ...(roles.includes('institute_admin')
                    ? [
                          {
                              to: { name: 'institute-overview', params },
                              label: t('auth.account.links.institute', { name }),
                          },
                      ]
                    : []),
                ...(roles.includes('instructor')
                    ? [
                          {
                              to: { name: 'instructor-workspace', params },
                              label: t('auth.account.links.instructor', { name }),
                          },
                      ]
                    : []),
                ...(roles.includes('student')
                    ? [{ to: { name: 'student-workspace', params }, label: t('auth.account.links.student', { name }) }]
                    : []),
            ];
        }),
        ...(offersGuardianPanel(auth.user)
            ? [{ to: { name: 'guardian' }, label: t('auth.account.links.guardian') }]
            : []),
        ...((applicant?.applications ?? 0) > 0
            ? [{ to: { name: 'applications' }, label: t('auth.account.links.applications') }]
            : []),
        ...((instructorApplicant?.applications ?? 0) > 0
            ? [{ to: { name: 'instructor-applications' }, label: t('auth.account.links.instructorApplications') }]
            : []),
        ...(auth.needsAccountSetup && (applicant?.applications ?? 0) === 0 && applicant?.can_create_application
            ? [{ to: { name: 'application-new' }, label: t('auth.account.links.registerInstitute') }]
            : []),
        ...(auth.needsAccountSetup &&
        (instructorApplicant?.applications ?? 0) === 0 &&
        instructorApplicant?.can_apply !== false
            ? [{ to: { name: 'instructor-application-new' }, label: t('auth.account.links.applyInstructor') }]
            : []),
        ...(auth.needsAccountSetup && !offersGuardianPanel(auth.user) && auth.user?.guardian?.can_apply !== false
            ? [{ to: { name: 'guardian-enrolment-new' }, label: t('auth.account.links.enrolChild') }]
            : []),
    ];
});

const inactiveMemberships = computed(() => (auth.user?.memberships ?? []).filter((membership) => !membership.usable));

async function logout(): Promise<void> {
    busy.value = true;
    failed.value = false;
    // Chosen before signing out, while the account is still known.
    const destination = signInRouteFor(route, auth.user);

    try {
        await auth.logout();
        await router.replace({ name: destination });
    } catch {
        failed.value = true;
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthLayout>
        <div v-if="auth.user" class="auth-step is-active" data-page="account">
            <h2 class="auth-step__title">{{ t('auth.account.title') }}</h2>
            <p class="auth-step__sub">{{ greeting }}</p>

            <AuthAlert
                v-if="denialMessage"
                tone="info"
                :title="t('auth.account.denied.title')"
                :message="denialMessage"
            />
            <AuthAlert v-if="noticeMessage" tone="success" :message="noticeMessage" />
            <AuthAlert v-if="failed" :message="t('errors.unexpected')" />

            <AuthAlert
                v-if="auth.needsAccountSetup"
                tone="info"
                :title="t('auth.account.setupRequired.title')"
                :message="t('auth.account.setupRequired.text')"
            />

            <AuthAlert
                v-for="membership in inactiveMemberships"
                :key="membership.id"
                tone="info"
                :message="
                    t('auth.account.membershipInactive', {
                        name: localizedName(locale, membership.institute.name, membership.institute.name_en),
                    })
                "
            />

            <div v-if="links.length" class="account-actions">
                <RouterLink v-for="link in links" :key="link.label" class="btn btn--ghost btn--block" :to="link.to">
                    {{ link.label }}
                </RouterLink>
            </div>

            <dl class="account-facts">
                <div v-for="identity in auth.user.identities" :key="identity.type" class="account-facts__row">
                    <dt>{{ t(`auth.account.identityTypes.${identity.type}`) }}</dt>
                    <dd>
                        <span dir="ltr">{{ identity.value }}</span>
                        <span v-if="!identity.verified" class="account-facts__meta">{{
                            t('auth.account.unverified')
                        }}</span>
                    </dd>
                </div>
            </dl>

            <div class="account-actions">
                <RouterLink class="btn btn--ghost btn--block" :to="{ name: 'account-password' }">
                    {{ t('auth.account.changePassword') }}
                </RouterLink>
                <button
                    type="button"
                    class="btn btn--brand btn--block"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                    @click="logout"
                >
                    {{ busy ? t('auth.account.loggingOut') : t('auth.account.logout') }}
                </button>
            </div>
        </div>
    </AuthLayout>
</template>
