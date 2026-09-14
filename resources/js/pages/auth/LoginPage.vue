<script setup lang="ts">
/**
 * The guardian sign-in page. Authentication is connected to the API in Phase
 * 1C: until then the page starts at the phone step, validates the number, and
 * explains that no code is sent. It never simulates success, shows profiles,
 * or creates a session.
 */
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

import LoginSteps from '@/components/auth/LoginSteps.vue';
import PhoneStep from '@/components/auth/PhoneStep.vue';
import AuthLayout from '@/layouts/AuthLayout.vue';

const { t } = useI18n();

const pending = ref(false);
</script>

<template>
    <AuthLayout>
        <LoginSteps current="phone" />
        <PhoneStep :notice="pending ? t('auth.phone.pending') : ''" @submit="pending = true" @edit="pending = false" />
    </AuthLayout>
</template>
