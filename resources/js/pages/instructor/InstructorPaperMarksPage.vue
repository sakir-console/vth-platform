<script setup lang="ts">
/**
 * Paper marks for one paper check (T13–T15, §9.3). Without a child the page
 * shows the roster in roll order (entered, absent, not entered); with
 * `?enrollment=<ULID>` it opens that child's sheet in `PaperSheetForm`.
 * "সংরক্ষণ করে পরের জন" saves and opens `next_enrollment_id` (or the roster
 * when every child has a sheet). Unsaved marks live in component memory only
 * and the page warns before they are lost (§9.7). Every read and save is
 * recorded by the server.
 */
import '@css/panel/assessments.css';

import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate, RouterLink, useRoute, useRouter } from 'vue-router';

import type { PaperSheet, PaperSheetInput, PaperSheetStatus } from '@/api/assessments';
import { ApiError } from '@/api/errors';
import PaperSheetForm from '@/components/assessment/PaperSheetForm.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import { useInstructorNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { ULID } from '@/router/meta';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { ASSESSMENT_ERROR_KEYS, assessmentErrorMessage } from '@/utils/assessments';

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const assessmentId = computed(() => String(route.params.assessmentId));

const ULID_ONLY = new RegExp(`^${ULID}$`);
/** The child whose sheet is open: a ULID in `?enrollment`, anything else shows the roster. */
const enrollmentId = computed(() => {
    const value = route.query.enrollment;

    return typeof value === 'string' && ULID_ONLY.test(value) ? value : null;
});

// Both loaders clear on a change of check; only the one the address needs loads again.
const scope = useRouteScope('instituteId', 'assignmentId', 'assessmentId');
const roster = useLoader(
    (signal) => api.paperSheets(instituteId.value, assignmentId.value, assessmentId.value, signal),
    { scope, reload: () => Promise.resolve() },
);
const sheet = useLoader(
    (signal) => api.paperSheet(instituteId.value, assignmentId.value, assessmentId.value, enrollmentId.value!, signal),
    { scope, reload: () => load() },
);

const busy = ref(false);
const status = ref('');
const saveError = ref('');
const notice = ref('');
const dirty = ref(false);
const heading = ref<HTMLElement | null>(null);

function load(): Promise<void> {
    return enrollmentId.value === null ? roster.run() : sheet.run();
}

const assessment = computed(() =>
    enrollmentId.value === null ? roster.data.value?.assessment : sheet.data.value?.assessment,
);
const title = computed(() =>
    assessment.value
        ? t('assessments.marks.title', { title: assessment.value.title })
        : t('assessments.builder.enterMarks'),
);
const readonly = computed(() => {
    const current = sheet.data.value?.assessment;

    return current === undefined || current.status !== 'published' || current.phase === 'upcoming';
});

const STATUS_KEYS: Record<PaperSheetStatus, string> = {
    entered: 'assessments.marks.statusEntered',
    absent: 'assessments.marks.statusAbsent',
    not_entered: 'assessments.marks.statusNotEntered',
};
const STATUS_TONES: Record<PaperSheetStatus, string> = {
    entered: 'status-badge--success',
    absent: 'status-badge--warning',
    not_entered: '',
};

function sheetTitle(current: PaperSheet): string {
    return current.student.roll_number
        ? t('assessments.marks.sheetTitle', { name: current.student.display_name, roll: current.student.roll_number })
        : t('assessments.marks.sheetTitleNoRoll', { name: current.student.display_name });
}

function failureMessage(error: unknown): string {
    const fields = Object.values(fieldErrorsOf(error));

    if (fields.length > 0) {
        return fields[0]!;
    }

    return error instanceof ApiError && ASSESSMENT_ERROR_KEYS.has(error.code)
        ? assessmentErrorMessage(error, t)
        : t('assessments.marks.saveError');
}

async function save(input: PaperSheetInput, next: boolean): Promise<void> {
    const current = sheet.data.value;

    if (current === null || busy.value) {
        return;
    }

    busy.value = true;
    saveError.value = '';
    status.value = '';

    try {
        const saved = await api.savePaperSheet(
            instituteId.value,
            assignmentId.value,
            assessmentId.value,
            current.student.enrollment_id,
            input,
        );
        dirty.value = false;
        status.value = t('assessments.marks.saved', { name: saved.student.display_name });

        if (!next) {
            sheet.data.value = saved;

            return;
        }

        if (saved.next_enrollment_id === null) {
            notice.value = t('assessments.marks.allDone');
            await router.push({ query: {} });
        } else {
            await router.push({ query: { enrollment: saved.next_enrollment_id } });
        }
    } catch (error) {
        saveError.value = failureMessage(error);

        // Another save of this sheet committed first: show its latest state; the teacher's marks are replaced.
        if (error instanceof ApiError && error.code === 'resource.conflict') {
            dirty.value = false;
            await sheet.run();
        }
    } finally {
        busy.value = false;
    }
}

watch(enrollmentId, async (next, previous) => {
    if (next === previous) {
        return;
    }

    saveError.value = '';

    if (next !== null) {
        notice.value = '';
    }

    await load();

    if (next !== null) {
        await nextTick();
        heading.value?.focus();
    }
});

const confirmLeave = (): boolean => (dirty.value ? window.confirm(t('assessments.marks.unsaved')) : true);

onBeforeRouteUpdate((to, from) => (to.query.enrollment === from.query.enrollment ? true : confirmLeave()));
onBeforeRouteLeave(confirmLeave);

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (dirty.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    void load();
});
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload));
</script>

<template>
    <PanelLayout :nav="nav" :title="title" :lede="t('assessments.marks.lede')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'instructor-assessment', params: { instituteId, assignmentId, assessmentId } }"
                >{{ t('assessments.marks.back') }}</RouterLink
            >
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <!-- The roster. -->
        <LoadState
            v-if="enrollmentId === null"
            :loading="roster.loading.value"
            :error="roster.error.value"
            @retry="roster.run"
        >
            <section v-if="roster.data.value" class="check-section" aria-labelledby="marks-roster">
                <h2 id="marks-roster" class="check-section__title">{{ t('assessments.marks.roster') }}</h2>
                <p v-if="roster.data.value.assessment.status === 'closed'" class="p-note">
                    {{ t('assessments.marks.readOnly') }}
                </p>
                <p v-else-if="roster.data.value.assessment.phase === 'upcoming'" class="p-note">
                    {{ t('assessments.marks.notOpenYet') }}
                </p>
                <p v-if="roster.data.value.children.length === 0" class="p-empty">
                    {{ t('assessments.results.childrenEmpty') }}
                </p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table data-table--cards">
                        <caption class="sr-only">
                            {{
                                t('assessments.marks.roster')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('assessments.marks.rosterColumns.roll') }}</th>
                                <th scope="col">{{ t('assessments.marks.rosterColumns.name') }}</th>
                                <th scope="col">{{ t('assessments.marks.rosterColumns.status') }}</th>
                                <th scope="col">{{ t('assessments.marks.rosterColumns.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="child in roster.data.value.children"
                                :key="child.student.enrollment_id"
                                data-testid="marks-child"
                            >
                                <td class="data-table__nowrap" :data-label="t('assessments.marks.rosterColumns.roll')">
                                    <span dir="ltr">
                                        {{ child.student.roll_number ?? t('assessments.results.none') }}</span
                                    >
                                </td>
                                <th scope="row">{{ child.student.display_name }}</th>
                                <td :data-label="t('assessments.marks.rosterColumns.status')">
                                    <span class="status-badge" :class="STATUS_TONES[child.status]">{{
                                        t(STATUS_KEYS[child.status])
                                    }}</span>
                                </td>
                                <td>
                                    <RouterLink
                                        class="btn btn--ghost btn--sm"
                                        :to="{ query: { enrollment: child.student.enrollment_id } }"
                                        :aria-label="
                                            t('assessments.marks.openLabel', { name: child.student.display_name })
                                        "
                                        >{{
                                            child.status === 'not_entered'
                                                ? t('assessments.marks.open')
                                                : t('assessments.marks.edit')
                                        }}</RouterLink
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p class="sr-only" role="status" aria-live="polite">{{ status }}</p>
            </section>
        </LoadState>

        <!-- One child's sheet. -->
        <LoadState v-else :loading="sheet.loading.value" :error="sheet.error.value" @retry="sheet.run">
            <section v-if="sheet.data.value" class="check-section" aria-labelledby="marks-sheet">
                <RouterLink class="btn btn--ghost btn--sm" :to="{ query: {} }" data-testid="marks-back-to-roster">{{
                    t('assessments.marks.backToRoster')
                }}</RouterLink>
                <h2 id="marks-sheet" ref="heading" class="check-section__title" tabindex="-1">
                    {{ sheetTitle(sheet.data.value) }}
                </h2>
                <p class="bank-card__meta">
                    <span class="status-badge" :class="STATUS_TONES[sheet.data.value.status]">{{
                        t(STATUS_KEYS[sheet.data.value.status])
                    }}</span>
                    <template v-if="sheet.data.value.result">
                        ·
                        {{
                            t('assessments.marks.result', {
                                total: formatInteger(sheet.data.value.result.total),
                                correct: formatInteger(sheet.data.value.result.correct),
                            })
                        }}
                    </template>
                    <template v-if="sheet.data.value.entered_by?.display_name">
                        · {{ t('assessments.marks.enteredBy', { name: sheet.data.value.entered_by.display_name }) }}
                    </template>
                </p>
                <p v-if="sheet.data.value.assessment.status === 'closed'" class="p-note">
                    {{ t('assessments.marks.readOnly') }}
                </p>
                <p v-else-if="sheet.data.value.assessment.phase === 'upcoming'" class="p-note">
                    {{ t('assessments.marks.notOpenYet') }}
                </p>
                <PaperSheetForm
                    :sheet="sheet.data.value"
                    :readonly="readonly"
                    :busy="busy"
                    :status="status"
                    :error="saveError"
                    @save="save"
                    @dirty="dirty = $event"
                />
            </section>
        </LoadState>
    </PanelLayout>
</template>
