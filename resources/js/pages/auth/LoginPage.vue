<script setup lang="ts">
/**
 * Guardian and student sign-in with a password. The Guardian / Student choice
 * only shapes the identifier field; the server authenticates the identity and
 * the account's access is resolved from server records, never from this form.
 */
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import LoginForm from '@/components/auth/LoginForm.vue';
import LoginModeTabs, { type LearnerAudience } from '@/components/auth/LoginModeTabs.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';

const { t } = useI18n();

const audience = ref<LearnerAudience>('guardian');
</script>

<template>
    <AuthLayout>
        <div class="auth-step is-active" data-page="login">
            <h2 class="auth-step__title">{{ t('auth.login.title') }}</h2>
            <p class="auth-step__sub">{{ t('auth.login.subtitle') }}</p>

            <LoginModeTabs v-model="audience" />
            <LoginForm :key="audience" :audience="audience" />

            <p v-if="audience === 'guardian'" class="auth-step__note auth-step__note--center">
                {{ t('auth.login.guardianRegisterPrompt') }}
                <RouterLink :to="{ name: 'guardian-registration' }">{{
                    t('auth.login.guardianRegisterLink')
                }}</RouterLink>
            </p>

            <p class="auth-step__note auth-step__note--center">
                {{ t('auth.login.staffPrompt') }}
                <RouterLink to="/staff/login">{{ t('auth.login.staffLink') }}</RouterLink>
            </p>
        </div>
    </AuthLayout>
</template>
