<script setup lang="ts">
/**
 * Authenticated password change. When the account must change its password
 * (a temporary password), this is the only page available until it is done.
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import { ApiError, CLIENT_ERROR_CODES } from '@/api';
import AuthAlert from '@/components/auth/AuthAlert.vue';
import PasswordField from '@/components/auth/PasswordField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import AuthLayout from '@/layouts/AuthLayout.vue';
import { useAuthStore } from '@/stores/auth';

const MIN_LENGTH = 8;

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
const router = useRouter();
const auth = useAuthStore();

const guidanceId = useId();
const currentField = ref<InstanceType<typeof PasswordField> | null>(null);
const newField = ref<InstanceType<typeof PasswordField> | null>(null);
const confirmField = ref<InstanceType<typeof PasswordField> | null>(null);

const current = ref('');
const next = ref('');
const confirmation = ref('');
const busy = ref(false);
const alert = ref('');
const errors = ref({ current: '', next: '', confirmation: '' });

const forced = computed(() => auth.mustChangePassword);

async function focusFirstError(): Promise<void> {
    await nextTick();

    if (errors.value.current) {
        currentField.value?.focus();
    } else if (errors.value.next) {
        newField.value?.focus();
    } else if (errors.value.confirmation) {
        confirmField.value?.focus();
    }
}

async function submit(): Promise<void> {
    alert.value = '';
    errors.value = {
        current: current.value === '' ? t('auth.changePassword.currentRequired') : '',
        next:
            next.value.length < MIN_LENGTH
                ? t('auth.changePassword.guidance.length', { min: formatNumber(MIN_LENGTH) })
                : '',
        confirmation: confirmation.value !== next.value ? t('auth.changePassword.mismatch') : '',
    };

    if (errors.value.current || errors.value.next || errors.value.confirmation) {
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        await auth.changePassword({
            current_password: current.value,
            password: next.value,
            password_confirmation: confirmation.value,
        });
        await router.replace({ name: 'account' });
    } catch (error) {
        if (error instanceof ApiError && error.code === 'validation.failed') {
            errors.value = {
                current: error.fieldErrors.current_password?.[0] ?? '',
                next: error.fieldErrors.password?.[0] ?? '',
                confirmation: error.fieldErrors.password_confirmation?.[0] ?? '',
            };
        } else if (error instanceof ApiError && error.code === 'auth.current_password_incorrect') {
            errors.value = { current: t('auth.changePassword.currentIncorrect'), next: '', confirmation: '' };
        } else if (error instanceof ApiError && error.status === 401) {
            auth.handleUnauthenticated();
            await router.replace({ name: 'login' });

            return;
        } else if (error instanceof ApiError && error.code === 'auth.too_many_attempts') {
            alert.value = t('auth.errors.too_many_attempts', {
                seconds: formatNumber(Math.max(1, Number(error.details.retry_after ?? 60))),
            });
        } else if (error instanceof ApiError && error.code === CLIENT_ERROR_CODES.network) {
            alert.value = t('errors.network');
        } else {
            alert.value = t('errors.unexpected');
        }

        current.value = '';
        await focusFirstError();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <AuthLayout>
        <form class="auth-step is-active" data-page="change-password" novalidate @submit.prevent="submit">
            <h2 class="auth-step__title">{{ t('auth.changePassword.title') }}</h2>
            <p class="auth-step__sub">{{ t('auth.changePassword.subtitle') }}</p>

            <AuthAlert v-if="forced" tone="info" :message="t('auth.changePassword.required')" />
            <AuthAlert v-if="alert" :message="alert" />

            <PasswordField
                ref="currentField"
                v-model="current"
                name="current_password"
                :label="t('auth.changePassword.current')"
                autocomplete="current-password"
                :error="errors.current"
            />
            <PasswordField
                ref="newField"
                v-model="next"
                name="password"
                :label="t('auth.changePassword.new')"
                autocomplete="new-password"
                :error="errors.next"
                :hint-id="guidanceId"
            />
            <div :id="guidanceId" class="password-guidance">
                <p class="password-guidance__title">{{ t('auth.changePassword.guidance.title') }}</p>
                <ul>
                    <li>{{ t('auth.changePassword.guidance.length', { min: formatNumber(MIN_LENGTH) }) }}</li>
                    <li>{{ t('auth.changePassword.guidance.passphrase') }}</li>
                    <li>{{ t('auth.changePassword.guidance.unique') }}</li>
                </ul>
            </div>
            <PasswordField
                ref="confirmField"
                v-model="confirmation"
                name="password_confirmation"
                :label="t('auth.changePassword.confirm')"
                autocomplete="new-password"
                :error="errors.confirmation"
            />

            <button
                class="btn btn--brand btn--block btn--lg"
                :class="{ 'is-busy': busy }"
                type="submit"
                :disabled="busy"
                :aria-busy="busy ? 'true' : undefined"
            >
                {{ busy ? t('auth.changePassword.submitting') : t('auth.changePassword.submit') }}
            </button>

            <p v-if="!forced" class="auth-step__note auth-step__note--center">
                <RouterLink :to="{ name: 'account' }">{{ t('auth.changePassword.cancel') }}</RouterLink>
            </p>
        </form>
    </AuthLayout>
</template>
