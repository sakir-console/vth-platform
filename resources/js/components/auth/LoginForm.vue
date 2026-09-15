<script setup lang="ts">
/**
 * Password sign-in form shared by /login (guardian, student) and /staff/login.
 * The audience only shapes the identifier field; the server authenticates the
 * identity and nothing here decides what the account may access.
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';

import { ApiError, CLIENT_ERROR_CODES } from '@/api';
import type { LoginMode } from '@/api/auth';
import AppIcon from '@/components/ui/AppIcon.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { safeRedirect } from '@/router/guards';
import { useAuthStore } from '@/stores/auth';

import AuthAlert from './AuthAlert.vue';
import PasswordField from './PasswordField.vue';
import RecoveryGuidance from './RecoveryGuidance.vue';

export type SignInAudience = 'guardian' | 'student' | 'staff';

const props = defineProps<{ audience: SignInAudience }>();

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const FIELDS: Record<SignInAudience, { mode: LoginMode; type: 'tel' | 'text'; inputmode: 'tel' | 'text' | 'email' }> = {
    guardian: { mode: 'phone', type: 'tel', inputmode: 'tel' },
    student: { mode: 'username', type: 'text', inputmode: 'text' },
    staff: { mode: 'phone_or_email', type: 'text', inputmode: 'email' },
};

const field = computed(() => FIELDS[props.audience]);

const identifierId = useId();
const identifierErrorId = useId();
const identifierHintId = useId();
const identifierInput = ref<HTMLInputElement | null>(null);
const passwordField = ref<InstanceType<typeof PasswordField> | null>(null);

const identifier = ref('');
const password = ref('');
const busy = ref(false);
const errors = ref<{ identifier: string; password: string }>({ identifier: '', password: '' });
const alert = ref('');

function errorMessage(error: unknown): string {
    if (!(error instanceof ApiError)) {
        return t('errors.unexpected');
    }

    switch (error.code) {
        case 'auth.invalid_credentials':
        case 'auth.account_pending':
        case 'auth.account_suspended':
        case 'auth.temporary_password_expired':
            return t(`auth.errors.${error.code.slice('auth.'.length)}`);
        case 'auth.too_many_attempts':
        case 'http.rate_limited': {
            const seconds = Number(error.details.retry_after ?? 60);

            return t('auth.errors.too_many_attempts', { seconds: formatNumber(Math.max(1, seconds)) });
        }
        case 'auth.csrf_token_mismatch':
            return t('auth.errors.session_expired');
        case CLIENT_ERROR_CODES.network:
            return t('errors.network');
        default:
            return error.message || t('errors.unexpected');
    }
}

async function submit(): Promise<void> {
    alert.value = '';
    errors.value = {
        identifier: identifier.value.trim() === '' ? t(`auth.validation.identifierRequired.${props.audience}`) : '',
        password: password.value === '' ? t('auth.validation.passwordRequired') : '',
    };

    if (errors.value.identifier || errors.value.password) {
        await nextTick();
        (errors.value.identifier ? identifierInput.value : passwordField.value)?.focus();

        return;
    }

    busy.value = true;

    try {
        const me = await auth.login(identifier.value.trim(), password.value, field.value.mode);
        const destination = me.account.must_change_password
            ? { name: 'account-password' }
            : (safeRedirect(route.query.redirect) ?? { name: 'account' });

        await router.replace(destination);
    } catch (error) {
        password.value = '';

        if (error instanceof ApiError && error.code === 'validation.failed') {
            errors.value = {
                identifier: error.fieldErrors.identifier?.[0] ?? '',
                password: error.fieldErrors.password?.[0] ?? '',
            };
        } else {
            alert.value = errorMessage(error);
        }

        await nextTick();
        (errors.value.identifier ? identifierInput.value : passwordField.value)?.focus();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <form class="login-form" novalidate :aria-busy="busy ? 'true' : undefined" @submit.prevent="submit">
        <AuthAlert v-if="alert" :message="alert" />

        <div class="field" :class="{ 'is-invalid': errors.identifier }">
            <label class="field__label" :for="identifierId">{{ t(`auth.identifier.${audience}.label`) }}</label>
            <span class="field__box">
                <input
                    :id="identifierId"
                    ref="identifierInput"
                    v-model="identifier"
                    name="identifier"
                    :type="field.type"
                    :inputmode="field.inputmode"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    :placeholder="t(`auth.identifier.${audience}.placeholder`)"
                    :aria-invalid="errors.identifier ? 'true' : undefined"
                    :aria-describedby="`${identifierErrorId} ${identifierHintId}`"
                    required
                />
            </span>
            <span :id="identifierHintId" class="field__hint">{{ t(`auth.identifier.${audience}.hint`) }}</span>
            <span :id="identifierErrorId" class="field__err">{{ errors.identifier }}</span>
        </div>

        <PasswordField
            ref="passwordField"
            v-model="password"
            :label="t('auth.password.label')"
            autocomplete="current-password"
            :error="errors.password"
        />

        <button
            class="btn btn--brand btn--block btn--lg"
            :class="{ 'is-busy': busy }"
            type="submit"
            :disabled="busy"
            :aria-busy="busy ? 'true' : undefined"
        >
            {{ busy ? t('auth.login.submitting') : t('auth.login.submit') }} <AppIcon name="arrow-right" />
        </button>

        <RecoveryGuidance :audience="audience === 'staff' ? 'staff' : 'learner'" />
    </form>
</template>
