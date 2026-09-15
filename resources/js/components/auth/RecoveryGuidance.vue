<script setup lang="ts">
/**
 * Truthful password-recovery guidance. V1 has no self-service reset: the
 * institute (or VTH support for institute admins) issues a temporary password.
 */
import { useI18n } from 'vue-i18n';

defineProps<{ audience: 'learner' | 'staff' }>();

const { t } = useI18n();
</script>

<template>
    <details class="auth-recovery">
        <summary>{{ t('auth.recovery.summary') }}</summary>
        <p>{{ t(`auth.recovery.${audience}`) }}</p>
    </details>
</template>
