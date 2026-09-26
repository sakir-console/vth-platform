<script setup lang="ts">
/**
 * Students of the institute without a planned or current enrolment in this
 * session. Enrolling uses the existing account and membership; nothing is
 * created here. A student already enrolled elsewhere is shown as such,
 * without naming the other institute.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import { ApiError } from '@/api';
import type { UnenrolledStudent } from '@/api/academics';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const sessionId = computed(() => String(route.params.sessionId));
const search = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
const page = computed(() => Number(route.query.page ?? 1));
const nav = useInstituteNav(instituteId);
const scope = useRouteScope('instituteId', 'sessionId');

const {
    data: students,
    loading,
    error,
    run,
} = useLoader(
    () =>
        api.unenrolledStudents(instituteId.value, sessionId.value, { q: search.value || undefined, page: page.value }),
    {
        scope,
        reset: () => {
            target.value = null;
            notice.value = '';
        },
    },
);

/** A closed session takes no new enrolments; the list stays readable. */
const closed = computed(() => students.value?.meta.session.status === 'closed');

const sections = ref<{ id: string; label: string }[]>([]);
const target = ref<UnenrolledStudent | null>(null);
const sectionId = ref('');
const roll = ref('');
const term = ref(search.value);
const busy = ref(false);
const dialogError = ref('');
const errors = ref<Record<string, string>>({});
const notice = ref('');

async function open(student: UnenrolledStudent): Promise<void> {
    errors.value = {};
    dialogError.value = '';
    notice.value = '';
    roll.value = '';
    target.value = student;

    if (sections.value.length === 0) {
        const session = await api.session(instituteId.value, sessionId.value);
        sections.value = session.classes.flatMap((entry) =>
            entry.sections
                .filter((section) => section.status === 'active')
                .map((section) => ({
                    id: section.id,
                    label: `${localizedName(locale.value, entry.level.name, entry.level.name_en)} — ${section.name}`,
                })),
        );
    }

    sectionId.value = sections.value[0]?.id ?? '';
}

function applySearch(): void {
    void router.replace({ query: { ...route.query, q: term.value || undefined, page: '1' } });
}

function go(next: number): void {
    void router.replace({ query: { ...route.query, page: String(next) } });
}

async function enrol(): Promise<void> {
    const student = target.value;

    if (student === null) {
        return;
    }

    busy.value = true;
    dialogError.value = '';
    errors.value = {};

    try {
        await api.enroll(instituteId.value, student.membership_id, sectionId.value, roll.value.trim() || null);
        notice.value = t('academics.unenrolled.enrolled', {
            name: student.student.display_name ?? t('institute.members.unnamed'),
        });
        target.value = null;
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

watch([search, page], () => void run());
onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('academics.unenrolled.title')"
        :lede="t('academics.unenrolled.lede')"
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

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <form class="p-filters" novalidate @submit.prevent="applySearch">
            <FormField v-slot="{ id, describedBy }" :label="t('academics.unenrolled.search')">
                <input
                    :id="id"
                    v-model="term"
                    class="p-field__control"
                    type="search"
                    name="q"
                    maxlength="120"
                    :aria-describedby="describedBy"
                />
            </FormField>
            <div class="p-actions">
                <button type="submit" class="btn btn--ghost">{{ t('panel.common.search') }}</button>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="students">
                <PanelAlert v-if="closed" tone="info" :message="t('academics.unenrolled.closed')" />
                <p v-if="students.data.length === 0" class="p-empty">{{ t('academics.unenrolled.empty') }}</p>
                <template v-else>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('academics.unenrolled.title')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('academics.unenrolled.columns.student') }}</th>
                                    <th scope="col">{{ t('academics.unenrolled.columns.username') }}</th>
                                    <th scope="col">{{ t('academics.unenrolled.columns.current') }}</th>
                                    <th v-if="!closed" scope="col">{{ t('academics.roster.columns.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="student in students.data" :key="student.membership_id">
                                    <td>{{ student.student.display_name ?? t('institute.members.unnamed') }}</td>
                                    <td class="data-table__nowrap" dir="ltr">{{ student.student.username }}</td>
                                    <td>
                                        {{
                                            student.current_enrollment === 'this_institute'
                                                ? t('academics.unenrolled.currentHere')
                                                : student.current_enrollment === 'elsewhere'
                                                  ? t('academics.unenrolled.currentElsewhere')
                                                  : t('academics.unenrolled.currentNone')
                                        }}
                                    </td>
                                    <td v-if="!closed">
                                        <button type="button" class="btn btn--ghost btn--sm" @click="open(student)">
                                            {{ t('academics.unenrolled.enrol') }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav :meta="students.meta" @page="go" />
                </template>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="target !== null"
            :title="
                t('academics.unenrolled.enrolTitle', {
                    name: target?.student.display_name ?? t('institute.members.unnamed'),
                })
            "
            :confirm-label="t('academics.unenrolled.enrol')"
            :busy="busy"
            :error="dialogError"
            @close="target = null"
            @confirm="enrol"
        >
            <FormField
                v-slot="{ id, describedBy }"
                :label="t('academics.unenrolled.chooseSection')"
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
                v-slot="{ id, describedBy, invalid }"
                :label="t('academics.roster.rollNumber')"
                :hint="t('academics.roster.rollHint')"
                :error="errors.roll_number"
            >
                <input
                    :id="id"
                    v-model="roll"
                    class="p-field__control"
                    name="roll_number"
                    maxlength="16"
                    dir="ltr"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
        </ConfirmDialog>
    </PanelLayout>
</template>
