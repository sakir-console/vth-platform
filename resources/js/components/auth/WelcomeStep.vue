<script setup lang="ts">
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';

defineProps<{ name: string }>();

const { t } = useI18n();
</script>

<template>
    <div class="auth-step is-active" data-step="done">
        <div class="done">
            <span class="done__tick" aria-hidden="true"><AppIcon name="check" /></span>
            <h2 class="auth-step__title">{{ t('auth.welcome.title', { name }) }}</h2>
            <p class="auth-step__sub">{{ t('auth.welcome.subtitle') }}</p>
            <!-- Learner dashboards arrive in a later phase. -->
            <ComingSoonLink class="btn btn--brand btn--block btn--lg"
                ><AppIcon name="book" /> {{ t('auth.welcome.cta') }}</ComingSoonLink
            >
        </div>
    </div>
</template>
