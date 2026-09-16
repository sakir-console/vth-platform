<script setup lang="ts">
/**
 * Academic sessions of the institute. A session is created as a draft, set up
 * with classes and sections, then activated; only one is active at a time.
 */
import { computed, onMounted, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { SessionInput } from '@/api/academics';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

const { t } = useI18n();
const { formatDate } = useDateFormat();
const route = useRoute();
const auth = useAuthStore();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(instituteId);
const canManage = computed(() => auth.hasInstitutePermission(instituteId.value, 'institute.academic_structure.manage'));

const {
    data: page,
    loading,
    error,
    run,
} = useLoader(() => api.sessions(instituteId.value), {
    scope: useRouteScope('instituteId'),
    reset: () => {
        creating.value = false;
        notice.value = '';
    },
});

const creating = ref(false);
const busy = ref(false);
const dialogError = ref('');
const notice = ref('');
const draft = ref<SessionInput>(nextYear());
const errors = ref<Record<string, string>>({});
const formId = useId();

function nextYear(): SessionInput {
    const year = new Date().getFullYear() + 1;

    return { name: String(year), starts_on: `${year}-01-01`, ends_on: `${year}-12-31` };
}

function open(): void {
    draft.value = nextYear();
    errors.value = {};
    dialogError.value = '';
    notice.value = '';
    creating.value = true;
}

async function create(): Promise<void> {
    busy.value = true;
    dialogError.value = '';
    errors.value = {};

    try {
        await api.createSession(instituteId.value, draft.value);
        creating.value = false;
        notice.value = t('academics.sessions.created');
        await run();
    } catch (failure) {
        errors.value = fieldErrorsOf(failure);
        dialogError.value = Object.values(errors.value)[0] ?? errorMessageOf(failure, t);
    } finally {
        busy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('academics.sessions.title')"
        :lede="t('academics.sessions.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template v-if="canManage" #actions>
            <button type="button" class="btn btn--brand" @click="open">{{ t('academics.sessions.create') }}</button>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="page">
                <p v-if="page.data.length === 0" class="p-empty">{{ t('academics.sessions.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('academics.sessions.title')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('academics.sessions.columns.name') }}</th>
                                <th scope="col">{{ t('academics.sessions.columns.dates') }}</th>
                                <th scope="col">{{ t('academics.sessions.columns.status') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="session in page.data" :key="session.id">
                                <td>
                                    <RouterLink
                                        :to="{
                                            name: 'institute-academic-session',
                                            params: { instituteId, sessionId: session.id },
                                        }"
                                        >{{ session.name }}</RouterLink
                                    >
                                </td>
                                <td class="data-table__nowrap">
                                    {{
                                        t('academics.sessions.dates', {
                                            start: formatDate(session.starts_on),
                                            end: formatDate(session.ends_on),
                                        })
                                    }}
                                </td>
                                <td>
                                    <span
                                        class="status-badge"
                                        :class="{
                                            'status-badge--success': session.status === 'active',
                                            'status-badge--info': session.status === 'draft',
                                        }"
                                        >{{ t(`academics.status.${session.status}`) }}</span
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="creating"
            :title="t('academics.sessions.createTitle')"
            :confirm-label="t('academics.sessions.save')"
            :busy="busy"
            :error="dialogError"
            @close="creating = false"
            @confirm="create"
        >
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('academics.sessions.name')"
                :hint="t('academics.sessions.nameHint')"
                :error="errors.name"
            >
                <input
                    :id="id"
                    v-model="draft.name"
                    class="p-field__control"
                    name="name"
                    maxlength="60"
                    required
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
            <div class="p-form__grid">
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('academics.sessions.startsOn')"
                    :error="errors.starts_on"
                >
                    <input
                        :id="id"
                        v-model="draft.starts_on"
                        class="p-field__control"
                        type="date"
                        name="starts_on"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('academics.sessions.endsOn')"
                    :hint="t('academics.sessions.datesHint')"
                    :error="errors.ends_on"
                >
                    <input
                        :id="id"
                        v-model="draft.ends_on"
                        class="p-field__control"
                        type="date"
                        name="ends_on"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
            </div>
            <p :id="formId" class="sr-only">{{ t('academics.sessions.lede') }}</p>
        </ConfirmDialog>
    </PanelLayout>
</template>
