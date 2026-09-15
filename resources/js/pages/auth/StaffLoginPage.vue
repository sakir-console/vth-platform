<script setup lang="ts">
/** Instructor, Institute Admin and Global Admin sign-in: phone or email with a password. */
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import LoginForm from '@/components/auth/LoginForm.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';

const { t } = useI18n();
</script>

<template>
    <AuthLayout>
        <div class="auth-step is-active" data-page="staff-login">
            <h2 class="auth-step__title">{{ t('auth.staff.title') }}</h2>
            <p class="auth-step__sub">{{ t('auth.staff.subtitle') }}</p>

            <LoginForm audience="staff" />

            <p class="auth-step__note auth-step__note--center">
                {{ t('auth.login.learnerPrompt') }}
                <RouterLink to="/login">{{ t('auth.login.learnerLink') }}</RouterLink>
            </p>
            <p class="auth-step__note auth-step__note--center">
                {{ t('auth.staff.registerPrompt') }}
                <RouterLink :to="{ name: 'institute-registration' }">{{ t('auth.staff.registerLink') }}</RouterLink>
            </p>
            <p class="auth-step__note auth-step__note--center">
                {{ t('auth.staff.instructorPrompt') }}
                <RouterLink :to="{ name: 'instructor-registration' }">{{ t('auth.staff.instructorLink') }}</RouterLink>
            </p>
        </div>
    </AuthLayout>
</template>
