<script setup lang="ts">
/**
 * One academic session: its classes with sections and subjects, and the
 * activate and close actions. Activation lists actionable conflicts instead
 * of changing anything when planned records cannot start.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import { ApiError } from '@/api';
import type { CatalogLevel } from '@/api/academics';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

type Dialog = 'add-class' | 'activate' | 'close';

interface Conflict {
    type: string;
    id: string;
    code: string;
}

/**
 * The conflict codes this page can word. An unknown code keeps the list
 * readable instead of showing the code itself, so the API may add codes.
 */
const CONFLICT_MESSAGES: Record<string, string> = {
    'enrollment.student_ineligible': 'academics.session.conflict.studentIneligible',
    'enrollment.current_elsewhere': 'academics.session.conflict.currentElsewhere',
    'instructor_assignment.instructor_ineligible': 'academics.session.conflict.instructorIneligible',
};

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const sessionId = computed(() => String(route.params.sessionId));
const nav = useInstituteNav(instituteId);

const {
    data: session,
    loading,
    error,
    run,
    sameScope,
} = useLoader(() => api.session(instituteId.value, sessionId.value), {
    scope: useRouteScope('instituteId', 'sessionId'),
    reset: () => {
        dialog.value = null;
        notice.value = '';
        conflicts.value = [];
    },
});

const catalog = ref<CatalogLevel[]>([]);
const dialog = ref<Dialog | null>(null);
const levelId = ref('');
const busy = ref(false);
const dialogError = ref('');
const notice = ref('');
const conflicts = ref<Conflict[]>([]);
const conflictTotal = ref(0);

const usedLevels = computed(() => (session.value?.classes ?? []).map((entry) => entry.level.id));
const availableLevels = computed(() => catalog.value.filter((level) => !usedLevels.value.includes(level.id)));

function levelName(level: { name: string; name_en: string }): string {
    return localizedName(locale.value, level.name, level.name_en);
}

function conflictText(conflict: Conflict): string {
    return t(CONFLICT_MESSAGES[conflict.code] ?? 'academics.session.conflict.other', {
        id: conflict.id.slice(-6),
    });
}

async function openAddClass(): Promise<void> {
    dialogError.value = '';
    notice.value = '';

    if (catalog.value.length === 0) {
        catalog.value = (await api.catalog(instituteId.value)).levels;
    }

    levelId.value = availableLevels.value[0]?.id ?? '';
    dialog.value = 'add-class';
}

function open(kind: Dialog): void {
    dialogError.value = '';
    notice.value = '';
    conflicts.value = [];
    dialog.value = kind;
}

async function confirm(): Promise<void> {
    const current = session.value;

    if (current === null || dialog.value === null) {
        return;
    }

    const stillCurrent = sameScope();
    busy.value = true;
    dialogError.value = '';

    try {
        if (dialog.value === 'add-class') {
            await api.addClass(instituteId.value, current.id, levelId.value);
        } else if (dialog.value === 'activate') {
            await api.activateSession(instituteId.value, current.id, current.version);
        } else {
            await api.closeSession(instituteId.value, current.id, current.version);
        }

        if (!stillCurrent()) {
            return;
        }

        notice.value = t(
            dialog.value === 'activate'
                ? 'academics.session.activated'
                : dialog.value === 'close'
                  ? 'academics.session.closed'
                  : 'academics.class.archived',
        );
        dialog.value = null;
        await run();
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }

        if (failure instanceof ApiError && failure.code === 'academic_session.activation_conflicts') {
            conflicts.value = (failure.details.conflicts as Conflict[] | undefined) ?? [];
            conflictTotal.value = Number(failure.details.conflict_count ?? conflicts.value.length);
            dialog.value = null;
        } else {
            dialogError.value = errorMessageOf(failure, t);

            if (failure instanceof ApiError && failure.status === 409) {
                await run();
            }
        }
    } finally {
        busy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="session?.name ?? t('academics.sessions.title')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'institute-academics', params: { instituteId } }">{{
                t('academics.session.back')
            }}</RouterLink>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />
        <PanelAlert
            v-if="conflicts.length"
            tone="warning"
            :title="t('academics.session.conflictsTitle')"
            :message="t('academics.session.conflictsLede')"
        >
            <ul class="p-steps">
                <li v-for="conflict in conflicts" :key="conflict.id">{{ conflictText(conflict) }}</li>
            </ul>
            <p v-if="conflictTotal > conflicts.length" class="p-note">
                {{ t('academics.session.conflictMore', { count: formatNumber(conflictTotal - conflicts.length) }) }}
            </p>
        </PanelAlert>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="session">
                <section class="panel-card" aria-labelledby="session-summary">
                    <h2 id="session-summary" class="panel-card__title">{{ session.name }}</h2>
                    <p>
                        <span
                            class="status-badge"
                            :class="{
                                'status-badge--success': session.status === 'active',
                                'status-badge--info': session.status === 'draft',
                            }"
                            >{{ t(`academics.status.${session.status}`) }}</span
                        >
                    </p>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('academics.sessions.columns.dates') }}</dt>
                            <dd>
                                {{
                                    t('academics.sessions.dates', {
                                        start: formatDate(session.starts_on),
                                        end: formatDate(session.ends_on),
                                    })
                                }}
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.class.students') }}</dt>
                            <dd>
                                {{
                                    t('academics.session.counts', {
                                        planned: formatNumber(session.enrollments.planned),
                                        active: formatNumber(session.enrollments.active),
                                    })
                                }}
                            </dd>
                        </div>
                    </dl>
                    <div class="p-actions">
                        <button
                            v-if="session.allowed_actions.add_class"
                            type="button"
                            class="btn btn--ghost"
                            @click="openAddClass"
                        >
                            {{ t('academics.session.addClass') }}
                        </button>
                        <button
                            v-if="session.allowed_actions.activate"
                            type="button"
                            class="btn btn--brand"
                            @click="open('activate')"
                        >
                            {{ t('academics.session.activate') }}
                        </button>
                        <button
                            v-if="session.allowed_actions.close"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('close')"
                        >
                            {{ t('academics.session.close') }}
                        </button>
                        <RouterLink
                            class="btn btn--ghost"
                            :to="{ name: 'institute-academic-assignments', params: { instituteId, sessionId } }"
                            >{{ t('academics.nav.assignments') }}</RouterLink
                        >
                        <RouterLink
                            class="btn btn--ghost"
                            :to="{ name: 'institute-academic-unenrolled', params: { instituteId, sessionId } }"
                            >{{ t('academics.unenrolled.title') }}</RouterLink
                        >
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="session-classes">
                    <h2 id="session-classes" class="panel-card__title">{{ t('academics.session.classesHeading') }}</h2>
                    <p v-if="session.classes.length === 0" class="p-empty">{{ t('academics.session.classesEmpty') }}</p>
                    <ul v-else class="p-steps">
                        <li v-for="entry in session.classes" :key="entry.id">
                            <span>
                                <RouterLink
                                    :to="{
                                        name: 'institute-academic-class',
                                        params: { instituteId, sessionClassId: entry.id },
                                    }"
                                    >{{ levelName(entry.level) }}</RouterLink
                                >
                                <span class="p-facts__meta">
                                    {{ t('academics.class.sectionsHeading') }}:
                                    {{ formatNumber(entry.sections.length) }} ·
                                    {{ t('academics.class.subjectsHeading') }}:
                                    {{ formatNumber(entry.subjects.length) }}
                                </span>
                            </span>
                            <span v-if="entry.status !== 'active'" class="status-badge">{{
                                t('academics.status.archived')
                            }}</span>
                        </li>
                    </ul>
                </section>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="dialog !== null"
            :title="
                dialog === 'activate'
                    ? t('academics.session.activateTitle')
                    : dialog === 'close'
                      ? t('academics.session.closeTitle')
                      : t('academics.session.addClassTitle')
            "
            :text="
                dialog === 'activate'
                    ? t('academics.session.activateText')
                    : dialog === 'close'
                      ? t('academics.session.closeText')
                      : ''
            "
            :confirm-label="
                dialog === 'activate'
                    ? t('academics.session.activate')
                    : dialog === 'close'
                      ? t('academics.session.close')
                      : t('academics.session.addClass')
            "
            :danger="dialog === 'close'"
            :busy="busy"
            :error="dialogError"
            @close="dialog = null"
            @confirm="confirm"
        >
            <FormField
                v-if="dialog === 'add-class'"
                v-slot="{ id, describedBy }"
                :label="t('academics.session.chooseLevel')"
            >
                <select
                    :id="id"
                    v-model="levelId"
                    class="p-field__control"
                    name="academic_level_id"
                    :aria-describedby="describedBy"
                >
                    <option v-for="level in availableLevels" :key="level.id" :value="level.id">
                        {{ levelName(level) }}
                    </option>
                </select>
            </FormField>
        </ConfirmDialog>
    </PanelLayout>
</template>
