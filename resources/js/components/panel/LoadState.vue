<script setup lang="ts">
/**
 * Loading, failure and loaded states of a page. The action follows the
 * failure: retry for failures that may pass, sign in again for an ended
 * session, and a way back to the account when the record is missing or
 * access is refused, where retrying cannot help.
 */
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import { useAuthStore } from '@/stores/auth';
import { loadFailureMessage, loadFailureOf } from '@/utils/apiErrors';
import { signInRouteFor } from '@/utils/signIn';

import PanelAlert from './PanelAlert.vue';

const props = defineProps<{ loading: boolean; error: unknown }>();
const emit = defineEmits<{ retry: [] }>();

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();

const failure = computed(() => (props.error ? loadFailureOf(props.error) : null));
const message = computed(() => (props.error ? loadFailureMessage(props.error, t) : ''));
const signIn = computed(() => ({ name: signInRouteFor(route, null), query: { redirect: route.fullPath } }));

// A refusal can mean /me is out of date (a paused feature, a removed permission): refresh the navigation.
watch(failure, (value) => {
    if ((value === 'denied' || value === 'notFound') && auth.status === 'authenticated') {
        void auth.bootstrap(true).catch(() => undefined);
    }
});
</script>

<template>
    <p v-if="loading" class="p-empty" role="status">{{ t('panel.common.loading') }}</p>
    <div v-else-if="error" class="panel-card">
        <PanelAlert :message="message" />
        <div class="p-actions">
            <button
                v-if="failure === 'recoverable'"
                type="button"
                class="btn btn--ghost btn--sm"
                @click="emit('retry')"
            >
                {{ t('panel.common.retry') }}
            </button>
            <RouterLink v-else-if="failure === 'signedOut'" class="btn btn--ghost btn--sm" :to="signIn">{{
                t('panel.errors.signInAgain')
            }}</RouterLink>
            <RouterLink v-else class="btn btn--ghost btn--sm" :to="{ name: 'account' }">{{
                t('panel.errors.toAccount')
            }}</RouterLink>
        </div>
    </div>
    <slot v-else />
</template>
