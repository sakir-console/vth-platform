<script setup lang="ts">
/**
 * Teaching assignments of one session: one instructor per subject of a
 * section. Assignments made in a draft session start when the session is
 * activated; ending one closes that instructor's class list at once.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import { ApiError } from '@/api';
import type { AssignableInstructor, AssignmentRow } from '@/api/academics';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const sessionId = computed(() => String(route.params.sessionId));
const status = computed(() => (route.query.status === 'ended' ? 'ended' : 'live'));
const page = computed(() => Number(route.query.page ?? 1));
const nav = useInstituteNav(instituteId);
const scope = useRouteScope('instituteId', 'sessionId');

const {
    data: assignments,
    loading,
    error,
    run,
} = useLoader(() => api.assignments(instituteId.value, sessionId.value, { status: status.value, page: page.value }), {
    scope,
    reset: () => {
        dialog.value = null;
        notice.value = '';
    },
});

/** Sections and their subjects of the session, and the instructors who can take them. */
const sections = ref<{ id: string; label: string; subjects: { id: string; label: string }[] }[]>([]);
const instructors = ref<AssignableInstructor[]>([]);
const dialog = ref<'assign' | 'end' | 'cancel' | null>(null);
const target = ref<AssignmentRow | null>(null);
const membershipId = ref('');
const sectionId = ref('');
const classSubjectId = ref('');
const reason = ref('');
const busy = ref(false);
const dialogError = ref('');
const errors = ref<Record<string, string>>({});
const notice = ref('');

const subjects = computed(() => sections.value.find((section) => section.id === sectionId.value)?.subjects ?? []);

async function openAssign(): Promise<void> {
    errors.value = {};
    dialogError.value = '';
    notice.value = '';

    if (sections.value.length === 0) {
        const session = await api.session(instituteId.value, sessionId.value);
        sections.value = session.classes.flatMap((entry) =>
            entry.sections
                .filter((section) => section.status === 'active')
                .map((section) => ({
                    id: section.id,
                    label: `${localizedName(locale.value, entry.level.name, entry.level.name_en)} — ${section.name}`,
                    subjects: entry.subjects
                        .filter((subject) => subject.status === 'active')
                        .map((subject) => ({
                            id: subject.id,
                            label: localizedName(locale.value, subject.subject.name, subject.subject.name_en),
                        })),
                })),
        );
        instructors.value = (await api.assignableInstructors(instituteId.value, sessionId.value)).data;
    }

    membershipId.value = instructors.value[0]?.membership_id ?? '';
    sectionId.value = sections.value[0]?.id ?? '';
    classSubjectId.value = subjects.value[0]?.id ?? '';
    dialog.value = 'assign';
}

function open(kind: 'end' | 'cancel', row: AssignmentRow): void {
    errors.value = {};
    dialogError.value = '';
    notice.value = '';
    reason.value = '';
    target.value = row;
    dialog.value = kind;
}

function filter(next: string): void {
    void router.replace({ query: { ...route.query, status: next, page: '1' } });
}

function go(next: number): void {
    void router.replace({ query: { ...route.query, page: String(next) } });
}

async function confirm(): Promise<void> {
    busy.value = true;
    dialogError.value = '';
    errors.value = {};

    try {
        if (dialog.value === 'assign') {
            await api.assign(instituteId.value, membershipId.value, sectionId.value, classSubjectId.value);
            notice.value = t('academics.assignments.assigned');
        } else if (dialog.value === 'end' && target.value !== null) {
            await api.endAssignment(
                instituteId.value,
                target.value.id,
                reason.value.trim() || null,
                target.value.version,
            );
            notice.value = t('academics.assignments.ended');
        } else if (dialog.value === 'cancel' && target.value !== null) {
            await api.cancelAssignment(instituteId.value, target.value.id, target.value.version);
            notice.value = t('academics.assignments.cancelled');
        }

        dialog.value = null;
        await run();
    } catch (failure) {
        errors.value = fieldErrorsOf(failure);
        dialogError.value = Object.values(errors.value)[0] ?? errorMessageOf(failure, t);

        if (failure instanceof ApiError && failure.status === 409) {
            await run();
        }
    } finally {
        busy.value = false;
    }
}

watch(sectionId, () => {
    classSubjectId.value = subjects.value[0]?.id ?? '';
});
watch([status, page], () => void run());
onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('academics.assignments.title')"
        :lede="t('academics.assignments.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'institute-academic-session', params: { instituteId, sessionId } }"
                >{{ t('academics.unenrolled.back') }}</RouterLink
            >
        </template>

        <template #actions>
            <button type="button" class="btn btn--brand" @click="openAssign">
                {{ t('academics.assignments.add') }}
            </button>
            <button type="button" class="btn btn--ghost" @click="filter(status === 'live' ? 'ended' : 'live')">
                {{ status === 'live' ? t('academics.assignments.showEnded') : t('academics.assignments.showLive') }}
            </button>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="assignments">
                <p v-if="assignments.data.length === 0" class="p-empty">{{ t('academics.assignments.empty') }}</p>
                <template v-else>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('academics.assignments.title')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('academics.assignments.columns.instructor') }}</th>
                                    <th scope="col">{{ t('academics.assignments.columns.section') }}</th>
                                    <th scope="col">{{ t('academics.assignments.columns.subject') }}</th>
                                    <th scope="col">{{ t('academics.assignments.columns.status') }}</th>
                                    <th scope="col">{{ t('academics.assignments.columns.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in assignments.data" :key="row.id">
                                    <td>{{ row.instructor.display_name ?? t('institute.members.unnamed') }}</td>
                                    <td>{{ row.section.name }}</td>
                                    <td>{{ localizedName(locale, row.subject.name, row.subject.name_en) }}</td>
                                    <td>
                                        <span class="status-badge">{{ t(`academics.status.${row.status}`) }}</span>
                                    </td>
                                    <td>
                                        <button
                                            v-if="row.allowed_actions.end"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            @click="open('end', row)"
                                        >
                                            {{ t('academics.assignments.end') }}
                                        </button>
                                        <button
                                            v-if="row.allowed_actions.cancel"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            @click="open('cancel', row)"
                                        >
                                            {{ t('academics.assignments.cancel') }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav :meta="assignments.meta" @page="go" />
                </template>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="dialog !== null"
            :title="
                dialog === 'assign'
                    ? t('academics.assignments.addTitle')
                    : dialog === 'end'
                      ? t('academics.assignments.endTitle')
                      : t('academics.assignments.cancelTitle')
            "
            :text="
                dialog === 'end'
                    ? t('academics.assignments.endText')
                    : dialog === 'cancel'
                      ? t('academics.assignments.cancelText')
                      : ''
            "
            :confirm-label="dialog === 'assign' ? t('academics.assignments.add') : t('panel.common.save')"
            :danger="dialog === 'end'"
            :busy="busy"
            :error="dialogError"
            @close="dialog = null"
            @confirm="confirm"
        >
            <template v-if="dialog === 'assign'">
                <FormField
                    v-slot="{ id, describedBy }"
                    :label="t('academics.assignments.chooseInstructor')"
                    :error="errors.membership_id"
                >
                    <select
                        :id="id"
                        v-model="membershipId"
                        class="p-field__control"
                        name="membership_id"
                        :aria-describedby="describedBy"
                    >
                        <option v-for="option in instructors" :key="option.membership_id" :value="option.membership_id">
                            {{ option.instructor.display_name ?? t('institute.members.unnamed') }} ·
                            {{
                                t('academics.assignments.liveAssignments', {
                                    count: formatNumber(option.live_assignments),
                                })
                            }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    v-slot="{ id, describedBy }"
                    :label="t('academics.assignments.chooseSection')"
                    :error="errors.class_section_id"
                >
                    <select
                        :id="id"
                        v-model="sectionId"
                        class="p-field__control"
                        name="class_section_id"
                        :aria-describedby="describedBy"
                    >
                        <option v-for="section in sections" :key="section.id" :value="section.id">
                            {{ section.label }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    v-slot="{ id, describedBy }"
                    :label="t('academics.assignments.chooseSubject')"
                    :error="errors.class_subject_id"
                >
                    <select
                        :id="id"
                        v-model="classSubjectId"
                        class="p-field__control"
                        name="class_subject_id"
                        :aria-describedby="describedBy"
                    >
                        <option v-for="subject in subjects" :key="subject.id" :value="subject.id">
                            {{ subject.label }}
                        </option>
                    </select>
                </FormField>
            </template>

            <FormField
                v-else-if="dialog === 'end'"
                v-slot="{ id, describedBy }"
                :label="t('academics.assignments.endReason')"
                :hint="t('academics.assignments.endReasonHint')"
                :error="errors.reason"
            >
                <textarea
                    :id="id"
                    v-model="reason"
                    class="p-field__control"
                    name="reason"
                    maxlength="500"
                    :aria-describedby="describedBy"
                ></textarea>
            </FormField>
        </ConfirmDialog>
    </PanelLayout>
</template>
