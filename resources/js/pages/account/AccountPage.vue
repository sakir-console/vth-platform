<script setup lang="ts">
/**
 * Where a signed-in account lands in Phase 1C. Roles, memberships and
 * dashboards do not exist yet, so an account without contexts sees a truthful
 * "account setup required" state instead of a dashboard.
 */
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import AuthAlert from '@/components/auth/AuthAlert.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();

const busy = ref(false);
const failed = ref(false);

const greeting = computed(() =>
    auth.user?.display_name
        ? t('auth.account.greeting', { name: auth.user.display_name })
        : t('auth.account.greetingNoName'),
);

const noticeMessage = computed(() => (auth.notice === 'passwordChanged' ? t('auth.account.passwordChanged') : ''));

async function logout(): Promise<void> {
    busy.value = true;
    failed.value = false;

    try {
        await auth.logout();
        await router.replace({ name: 'login' });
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

            <AuthAlert v-if="noticeMessage" tone="success" :message="noticeMessage" />
            <AuthAlert v-if="failed" :message="t('errors.unexpected')" />

            <AuthAlert
                v-if="auth.needsAccountSetup"
                tone="info"
                :title="t('auth.account.setupRequired.title')"
                :message="t('auth.account.setupRequired.text')"
            />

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
