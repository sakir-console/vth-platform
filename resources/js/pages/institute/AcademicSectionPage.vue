<script setup lang="ts">
/**
 * The students of one section: current (planned and active) enrolments and
 * past ones. Roll numbers can change, a student can move to another section
 * of the same session, and an enrolment can end or be cancelled. Every write
 * is pinned to the enrolment version.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import { ApiError } from '@/api';
import type { EnrollmentRow } from '@/api/academics';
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

type Dialog = 'roll' | 'move' | 'end' | 'cancel';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const sectionId = computed(() => String(route.params.sectionId));
const status = computed(() => (route.query.status === 'ended' ? 'ended' : 'live'));
const page = computed(() => Number(route.query.page ?? 1));
const nav = useInstituteNav(instituteId);
const scope = useRouteScope('instituteId', 'sectionId');

const section = useLoader(() => api.section(instituteId.value, sectionId.value), { scope });
const roster = useLoader(
    () => api.roster(instituteId.value, sectionId.value, { status: status.value, page: page.value }),
    {
        scope,
        reset: () => {
            dialog.value = null;
            notice.value = '';
        },
    },
);

const dialog = ref<Dialog | null>(null);
const target = ref<EnrollmentRow | null>(null);
const roll = ref('');
const moveSectionId = ref('');
const endStatus = ref<'withdrawn' | 'transferred_out'>('withdrawn');
const endReason = ref('');
const busy = ref(false);
const dialogError = ref('');
const errors = ref<Record<string, string>>({});
const notice = ref('');

/** Active sections of the same session, loaded when a move is started. */
const moveTargets = ref<{ id: string; label: string }[]>([]);

async function loadMoveTargets(): Promise<void> {
    const current = section.data.value;

    if (current === null) {
        return;
    }

    const session = await api.session(instituteId.value, current.session.id);
    moveTargets.value = session.classes.flatMap((entry) =>
        entry.sections
            .filter((candidate) => candidate.status === 'active' && candidate.id !== current.id)
            .map((candidate) => ({
                id: candidate.id,
                label: `${localizedName(locale.value, entry.level.name, entry.level.name_en)} — ${candidate.name}`,
            })),
    );
    moveSectionId.value = moveTargets.value[0]?.id ?? '';
}

const dialogTitle = computed(
    () =>
        ({
            roll: t('academics.roster.changeRollTitle'),
            move: t('academics.roster.moveTitle'),
            end: t('academics.roster.endTitle'),
            cancel: t('academics.roster.cancelTitle'),
        })[dialog.value ?? 'roll'],
);

async function open(kind: Dialog, row: EnrollmentRow): Promise<void> {
    target.value = row;
    roll.value = row.roll_number ?? '';
    moveSectionId.value = '';
    endStatus.value = 'withdrawn';
    endReason.value = '';
    errors.value = {};
    dialogError.value = '';
    notice.value = '';
    dialog.value = kind;

    if (kind === 'move') {
        await loadMoveTargets();
    }
}

function filter(next: string): void {
    void router.replace({ query: { ...route.query, status: next, page: '1' } });
}

function go(next: number): void {
    void router.replace({ query: { ...route.query, page: String(next) } });
}

async function confirm(): Promise<void> {
    const row = target.value;

    if (row === null || dialog.value === null) {
        return;
    }

    busy.value = true;
    dialogError.value = '';
    errors.value = {};
    const rollValue = roll.value.trim() === '' ? null : roll.value.trim();

    try {
        if (dialog.value === 'roll') {
            await api.changeRoll(instituteId.value, row.id, rollValue, row.version);
            notice.value = t('academics.roster.rollSaved');
        } else if (dialog.value === 'move') {
            await api.moveEnrollment(instituteId.value, row.id, moveSectionId.value, rollValue, row.version);
            notice.value = t('academics.roster.moved');
        } else if (dialog.value === 'end') {
            await api.endEnrollment(instituteId.value, row.id, endStatus.value, endReason.value.trim(), row.version);
            notice.value = t('academics.roster.ended2');
        } else {
            await api.cancelEnrollment(instituteId.value, row.id, row.version);
            notice.value = t('academics.roster.cancelled');
        }

        dialog.value = null;
        await Promise.all([section.run(), roster.run()]);
    } catch (failure) {
        errors.value = fieldErrorsOf(failure);
        dialogError.value = Object.values(errors.value)[0] ?? errorMessageOf(failure, t);

        if (failure instanceof ApiError && failure.status === 409) {
            await roster.run();
        }
    } finally {
        busy.value = false;
    }
}

watch([status, page], () => void roster.run());

onMounted(() => {
    void section.run();
    void roster.run();
});
</script>

<template>
    <PanelLayout
        :title="
            section.data.value
                ? t('academics.roster.title', { name: section.data.value.name })
                : t('academics.roster.heading')
        "
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink
                v-if="section.data.value"
                class="panel-back"
                :to="{
                    name: 'institute-academic-class',
                    params: { instituteId, sessionClassId: section.data.value.class.id },
                }"
                >{{ t('academics.roster.back') }}</RouterLink
            >
        </template>

        <template v-if="section.data.value" #actions>
            <!-- A closed session or an archived section takes no new enrolments; the API refuses them too. -->
            <RouterLink
                v-if="section.data.value.session.status !== 'closed' && section.data.value.status === 'active'"
                class="btn btn--brand"
                :to="{
                    name: 'institute-academic-unenrolled',
                    params: { instituteId, sessionId: section.data.value.session.id },
                }"
                >{{ t('academics.roster.add') }}</RouterLink
            >
            <button type="button" class="btn btn--ghost" @click="filter(status === 'live' ? 'ended' : 'live')">
                {{ status === 'live' ? t('academics.roster.ended') : t('academics.roster.heading') }}
            </button>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <LoadState :loading="roster.loading.value" :error="roster.error.value" @retry="roster.run">
            <template v-if="roster.data.value">
                <p v-if="roster.data.value.data.length === 0" class="p-empty">
                    {{ status === 'live' ? t('academics.roster.empty') : t('academics.roster.endedEmpty') }}
                </p>
                <template v-else>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('academics.roster.heading')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('academics.roster.columns.roll') }}</th>
                                    <th scope="col">{{ t('academics.roster.columns.student') }}</th>
                                    <th scope="col">{{ t('academics.roster.columns.status') }}</th>
                                    <th scope="col">{{ t('academics.roster.columns.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in roster.data.value.data" :key="row.id">
                                    <td class="data-table__nowrap" dir="ltr">
                                        {{ row.roll_number ?? t('academics.roster.noRoll') }}
                                    </td>
                                    <td>
                                        <RouterLink
                                            :to="{
                                                name: 'institute-academic-enrollment',
                                                params: { instituteId, enrollmentId: row.id },
                                            }"
                                            >{{
                                                row.student.display_name ?? t('institute.members.unnamed')
                                            }}</RouterLink
                                        >
                                        <span class="data-table__meta" dir="ltr">{{ row.student.username }}</span>
                                    </td>
                                    <td>
                                        <span class="status-badge">{{ t(`academics.status.${row.status}`) }}</span>
                                    </td>
                                    <td>
                                        <button
                                            v-if="row.allowed_actions.change_roll"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            @click="open('roll', row)"
                                        >
                                            {{ t('academics.roster.changeRoll') }}
                                        </button>
                                        <button
                                            v-if="row.allowed_actions.move"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            @click="open('move', row)"
                                        >
                                            {{ t('academics.roster.move') }}
                                        </button>
                                        <button
                                            v-if="row.allowed_actions.end"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            @click="open('end', row)"
                                        >
                                            {{ t('academics.roster.end') }}
                                        </button>
                                        <button
                                            v-if="row.allowed_actions.cancel"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            @click="open('cancel', row)"
                                        >
                                            {{ t('academics.roster.cancel') }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav :meta="roster.data.value.meta" @page="go" />
                </template>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="dialog !== null"
            :title="dialogTitle"
            :text="
                dialog === 'end'
                    ? t('academics.roster.endText')
                    : dialog === 'cancel'
                      ? t('academics.roster.cancelText')
                      : dialog === 'move'
                        ? t('academics.roster.moveText')
                        : ''
            "
            :confirm-label="t('panel.common.save')"
            :danger="dialog === 'end' || dialog === 'cancel'"
            :busy="busy"
            :error="dialogError"
            @close="dialog = null"
            @confirm="confirm"
        >
            <FormField
                v-if="dialog === 'roll' || dialog === 'move'"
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

            <FormField
                v-if="dialog === 'move'"
                v-slot="{ id, describedBy }"
                :label="t('academics.roster.chooseSection')"
                :error="errors.class_section_id"
            >
                <select
                    :id="id"
                    v-model="moveSectionId"
                    class="p-field__control"
                    name="class_section_id"
                    :aria-describedby="describedBy"
                >
                    <option v-for="candidate in moveTargets" :key="candidate.id" :value="candidate.id">
                        {{ candidate.label }}
                    </option>
                </select>
            </FormField>

            <template v-if="dialog === 'end'">
                <fieldset class="p-choice">
                    <legend>{{ t('academics.roster.endStatus') }}</legend>
                    <label>
                        <input v-model="endStatus" type="radio" name="status" value="withdrawn" />
                        <span>{{ t('academics.roster.endWithdrawn') }}</span>
                    </label>
                    <label>
                        <input v-model="endStatus" type="radio" name="status" value="transferred_out" />
                        <span>{{ t('academics.roster.endTransferred') }}</span>
                    </label>
                </fieldset>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('academics.roster.endReason')"
                    :hint="t('academics.roster.endReasonHint')"
                    :error="errors.reason"
                >
                    <textarea
                        :id="id"
                        v-model="endReason"
                        class="p-field__control"
                        name="reason"
                        maxlength="500"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    ></textarea>
                </FormField>
            </template>
        </ConfirmDialog>
    </PanelLayout>
</template>
