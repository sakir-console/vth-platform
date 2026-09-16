<script setup lang="ts">
/**
 * One class of a session: its sections and subjects. Archiving is offered
 * only while nothing planned or current uses the record; the server checks
 * again and refuses otherwise.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import { ApiError } from '@/api';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

type Dialog =
    | { kind: 'add-section' }
    | { kind: 'add-subject' }
    | { kind: 'archive-class' }
    | { kind: 'archive-section'; id: string; version: number }
    | { kind: 'archive-subject'; id: string; version: number };

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const classId = computed(() => String(route.params.sessionClassId));
const nav = useInstituteNav(instituteId);

const {
    data: sessionClass,
    loading,
    error,
    run,
    sameScope,
} = useLoader(() => api.sessionClass(instituteId.value, classId.value), {
    scope: useRouteScope('instituteId', 'sessionClassId'),
    reset: () => {
        dialog.value = null;
        notice.value = '';
    },
});

const dialog = ref<Dialog | null>(null);
const sectionName = ref('');
const subjectId = ref('');
const busy = ref(false);
const dialogError = ref('');
const notice = ref('');

const level = computed(() =>
    sessionClass.value === null
        ? ''
        : localizedName(locale.value, sessionClass.value.level.name, sessionClass.value.level.name_en),
);

const title = computed(
    () =>
        ({
            'add-section': t('academics.class.addSection'),
            'add-subject': t('academics.class.addSubject'),
            'archive-class': t('academics.class.archiveClassTitle'),
            'archive-section': t('academics.class.archiveSectionTitle'),
            'archive-subject': t('academics.class.archiveSubjectTitle'),
        })[dialog.value?.kind ?? 'add-section'],
);

function open(next: Dialog): void {
    dialogError.value = '';
    notice.value = '';
    sectionName.value = '';
    subjectId.value = sessionClass.value?.available_subjects[0]?.id ?? '';
    dialog.value = next;
}

async function confirm(): Promise<void> {
    const current = dialog.value;
    const record = sessionClass.value;

    if (current === null || record === null) {
        return;
    }

    const stillCurrent = sameScope();
    busy.value = true;
    dialogError.value = '';

    try {
        if (current.kind === 'add-section') {
            await api.addSection(instituteId.value, record.id, sectionName.value.trim());
        } else if (current.kind === 'add-subject') {
            await api.addSubject(instituteId.value, record.id, subjectId.value);
        } else if (current.kind === 'archive-class') {
            await api.archiveClass(instituteId.value, record.id, record.version);
        } else if (current.kind === 'archive-section') {
            await api.archiveSection(instituteId.value, current.id, current.version);
        } else {
            await api.archiveSubject(instituteId.value, current.id, current.version);
        }

        if (!stillCurrent()) {
            return;
        }

        notice.value = t(current.kind.startsWith('archive') ? 'academics.class.archived' : 'panel.common.saved');
        dialog.value = null;
        await run();
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }

        dialogError.value = errorMessageOf(failure, t);

        if (failure instanceof ApiError && failure.status === 409) {
            await run();
        }
    } finally {
        busy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="level" :nav="nav" :nav-label="t('institute.navLabel')">
        <template #back>
            <RouterLink
                v-if="sessionClass"
                class="panel-back"
                :to="{
                    name: 'institute-academic-session',
                    params: { instituteId, sessionId: sessionClass.session.id },
                }"
                >{{ t('academics.class.back') }}</RouterLink
            >
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="sessionClass">
                <section class="panel-card" aria-labelledby="class-sections">
                    <h2 id="class-sections" class="panel-card__title">{{ t('academics.class.sectionsHeading') }}</h2>
                    <p v-if="sessionClass.sections.length === 0" class="p-empty">
                        {{ t('academics.class.sectionsEmpty') }}
                    </p>
                    <ul v-else class="p-steps">
                        <li v-for="section in sessionClass.sections" :key="section.id">
                            <span>
                                <RouterLink
                                    :to="{
                                        name: 'institute-academic-section',
                                        params: { instituteId, sectionId: section.id },
                                    }"
                                    >{{ section.name }}</RouterLink
                                >
                                <span class="p-facts__meta">
                                    {{ t('academics.class.students') }}:
                                    {{
                                        t('academics.session.counts', {
                                            planned: formatNumber(section.enrollments.planned),
                                            active: formatNumber(section.enrollments.active),
                                        })
                                    }}
                                </span>
                            </span>
                            <span class="p-actions">
                                <span v-if="section.status !== 'active'" class="status-badge">{{
                                    t('academics.status.archived')
                                }}</span>
                                <button
                                    v-else-if="sessionClass.allowed_actions.add_section"
                                    type="button"
                                    class="btn btn--ghost btn--sm"
                                    @click="open({ kind: 'archive-section', id: section.id, version: section.version })"
                                >
                                    {{ t('academics.class.archive') }}
                                </button>
                            </span>
                        </li>
                    </ul>
                    <div v-if="sessionClass.allowed_actions.add_section" class="p-actions">
                        <button type="button" class="btn btn--ghost" @click="open({ kind: 'add-section' })">
                            {{ t('academics.class.addSection') }}
                        </button>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="class-subjects">
                    <h2 id="class-subjects" class="panel-card__title">{{ t('academics.class.subjectsHeading') }}</h2>
                    <p v-if="sessionClass.subjects.length === 0" class="p-empty">
                        {{ t('academics.class.subjectsEmpty') }}
                    </p>
                    <ul v-else class="p-steps">
                        <li v-for="subject in sessionClass.subjects" :key="subject.id">
                            <span>
                                {{ localizedName(locale, subject.subject.name, subject.subject.name_en) }}
                                <span class="p-facts__meta">
                                    {{ t('academics.class.teachers') }}:
                                    {{
                                        t('academics.session.counts', {
                                            planned: formatNumber(subject.assignments.planned),
                                            active: formatNumber(subject.assignments.active),
                                        })
                                    }}
                                </span>
                            </span>
                            <span class="p-actions">
                                <span v-if="subject.status !== 'active'" class="status-badge">{{
                                    t('academics.status.archived')
                                }}</span>
                                <button
                                    v-else-if="subject.allowed_actions.archive"
                                    type="button"
                                    class="btn btn--ghost btn--sm"
                                    @click="open({ kind: 'archive-subject', id: subject.id, version: subject.version })"
                                >
                                    {{ t('academics.class.archive') }}
                                </button>
                            </span>
                        </li>
                    </ul>
                    <p v-if="sessionClass.available_subjects.length === 0" class="p-note">
                        {{ t('academics.class.allSubjectsAdded') }}
                    </p>
                    <div v-else-if="sessionClass.allowed_actions.add_subject" class="p-actions">
                        <button type="button" class="btn btn--ghost" @click="open({ kind: 'add-subject' })">
                            {{ t('academics.class.addSubject') }}
                        </button>
                    </div>
                </section>

                <div v-if="sessionClass.allowed_actions.archive" class="p-actions">
                    <button type="button" class="btn btn--ghost" @click="open({ kind: 'archive-class' })">
                        {{ t('academics.class.archive') }}
                    </button>
                </div>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="dialog !== null"
            :title="title"
            :text="dialog?.kind.startsWith('archive') ? t('academics.class.archiveText') : ''"
            :confirm-label="dialog?.kind.startsWith('archive') ? t('academics.class.archive') : t('panel.common.save')"
            :danger="dialog?.kind.startsWith('archive')"
            :busy="busy"
            :error="dialogError"
            @close="dialog = null"
            @confirm="confirm"
        >
            <FormField
                v-if="dialog?.kind === 'add-section'"
                v-slot="{ id, describedBy }"
                :label="t('academics.class.sectionName')"
                :hint="t('academics.class.sectionNameHint')"
            >
                <input
                    :id="id"
                    v-model="sectionName"
                    class="p-field__control"
                    name="name"
                    maxlength="32"
                    required
                    :aria-describedby="describedBy"
                />
            </FormField>
            <FormField
                v-else-if="dialog?.kind === 'add-subject'"
                v-slot="{ id, describedBy }"
                :label="t('academics.class.chooseSubject')"
            >
                <select
                    :id="id"
                    v-model="subjectId"
                    class="p-field__control"
                    name="subject_id"
                    :aria-describedby="describedBy"
                >
                    <option
                        v-for="subject in sessionClass?.available_subjects ?? []"
                        :key="subject.id"
                        :value="subject.id"
                    >
                        {{ localizedName(locale, subject.name, subject.name_en) }}
                    </option>
                </select>
            </FormField>
        </ConfirmDialog>
    </PanelLayout>
</template>
