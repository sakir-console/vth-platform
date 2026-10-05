<script setup lang="ts">
/**
 * Starts a lesson: the class and subject (always chosen as a pair, never by
 * subject alone), the kind, where it belongs in the current published
 * curriculum version and its title. The new draft opens in the editor.
 * Phase 5 adds practice sets and question sets; the misconception catalogue
 * links here with the kind and the curriculum already chosen.
 */
import '@css/panel/authoring.css';

import { computed, nextTick, onMounted, reactive, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import type { ContentAnchor, ContentKind } from '@/api/contentTypes';
import type { CurriculumOffering, CurriculumVersionDetail } from '@/api/curriculum';
import AnchorPicker from '@/components/authoring/AnchorPicker.vue';
import TextField from '@/components/authoring/fields/TextField.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { fieldErrorsOf, loadFailureMessage } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { studioErrorMessage } from '@/utils/studio';

const KINDS: readonly ContentKind[] = ['lesson', 'refresher', 'practice', 'question_set'];
const ANCHORS: readonly ContentAnchor[] = ['topic', 'concept'];

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const contentApi = useContentApi();
const curriculumApi = useCurriculumApi();
const nav = useAdminNav();

const { data: offerings, loading, error, run } = useLoader((signal) => curriculumApi.offerings(signal));

const form = reactive({
    level: '',
    subject: '',
    kind: (KINDS.find((kind) => kind === route.query.kind) ?? 'lesson') as ContentKind,
    anchor: 'topic' as ContentAnchor,
    topic: '',
    exercise: '',
    concepts: [] as string[],
    titleBn: '',
    titleEn: '',
});
const outline = shallowRef<CurriculumVersionDetail | null>(null);
const outlineLoading = ref(false);
const outlineError = ref('');
const errors = ref<Record<string, string>>({});
const failure = ref('');
const busy = ref(false);

const levels = computed(() => {
    const seen = new Map<string, CurriculumOffering['level']>();

    for (const offering of offerings.value ?? []) {
        seen.set(offering.level.id, offering.level);
    }

    return [...seen.values()].sort((a, b) => a.level_number - b.level_number);
});
const subjects = computed(() => (offerings.value ?? []).filter((offering) => offering.level.id === form.level));
const offering = computed(() => subjects.value.find((candidate) => candidate.subject.id === form.subject) ?? null);
const currentVersion = computed(() => offering.value?.curriculum?.current_version ?? null);

watch(
    () => form.level,
    () => {
        form.subject = '';
    },
);

/** The current published version of the chosen offering, whose topics and concepts the lesson may use. */
watch(currentVersion, async (version) => {
    outline.value = null;
    outlineError.value = '';
    form.topic = '';
    form.exercise = '';
    form.concepts = [];

    if (version === null) {
        return;
    }

    outlineLoading.value = true;

    try {
        const detail = await curriculumApi.version(version.id);

        if (currentVersion.value?.id === version.id) {
            outline.value = detail;
        }
    } catch (reason) {
        outlineError.value = loadFailureMessage(reason, t);
    } finally {
        outlineLoading.value = false;
    }
});

function check(): boolean {
    const found: Record<string, string> = {};
    const required = t('authoring.new.required');

    if (form.level === '') {
        found.level = required;
    }

    if (form.subject === '') {
        found.subject = required;
    }

    if (form.anchor === 'topic' && form.topic === '') {
        found.curriculum_topic_id = required;
    }

    if (form.anchor === 'concept' && form.concepts.length === 0) {
        found.learning_concept_ids = t('authoring.new.conceptRequired');
    }

    if (form.titleBn.trim() === '') {
        found['title.bn'] = required;
    }

    errors.value = found;

    return Object.keys(found).length === 0;
}

async function submit(): Promise<void> {
    failure.value = '';

    const curriculum = offering.value?.curriculum ?? null;

    if (!check() || curriculum === null) {
        return;
    }

    busy.value = true;

    try {
        const created = await contentApi.createContent({
            curriculum_id: curriculum.id,
            kind: form.kind,
            anchor: form.anchor,
            curriculum_topic_id: form.anchor === 'topic' ? form.topic : null,
            curriculum_exercise_id: form.anchor === 'topic' && form.exercise !== '' ? form.exercise : null,
            learning_concept_ids: [...form.concepts],
            title: { bn: form.titleBn.trim(), en: form.titleEn.trim() === '' ? null : form.titleEn.trim() },
        });
        await router.push({ name: 'admin-content-version', params: { contentVersionId: created.id } });
    } catch (reason) {
        errors.value = fieldErrorsOf(reason);
        failure.value = studioErrorMessage(reason, t);
    } finally {
        busy.value = false;
    }
}

/** A link from the misconception catalogue names the curriculum: its class and subject are chosen for the author. */
async function preselect(): Promise<void> {
    const wanted = typeof route.query.curriculum === 'string' ? route.query.curriculum : '';
    const match = (offerings.value ?? []).find((entry) => wanted !== '' && entry.curriculum?.id === wanted);

    if (match === undefined) {
        return;
    }

    form.level = match.level.id;
    await nextTick();
    form.subject = match.subject.id;
}

onMounted(async () => {
    await run();
    await preselect();
});
</script>

<template>
    <PanelLayout
        :title="t('authoring.new.title')"
        :lede="t('authoring.new.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabelContent')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'admin-contents' }">{{ t('authoring.new.back') }}</RouterLink>
        </template>

        <PanelAlert v-if="failure" :message="failure" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <form
                v-if="offerings"
                class="authoring-editor"
                novalidate
                data-testid="new-lesson-form"
                @submit.prevent="submit"
            >
                <section class="panel-card" aria-labelledby="new-offering-title">
                    <h2 id="new-offering-title" class="panel-card__title">{{ t('authoring.new.offering') }}</h2>
                    <div class="authoring-grid">
                        <FormField
                            v-slot="{ id, describedBy, invalid }"
                            :label="t('authoring.new.level')"
                            :error="errors.level ?? ''"
                        >
                            <select
                                :id="id"
                                v-model="form.level"
                                class="p-field__control"
                                name="level"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                            >
                                <option value="">{{ t('authoring.new.choose') }}</option>
                                <option v-for="entry in levels" :key="entry.id" :value="entry.id">
                                    {{ localizedName(locale, entry.name, entry.name_en) }}
                                </option>
                            </select>
                        </FormField>
                        <FormField
                            v-slot="{ id, describedBy, invalid }"
                            :label="t('authoring.new.subject')"
                            :error="errors.subject ?? ''"
                        >
                            <select
                                :id="id"
                                v-model="form.subject"
                                class="p-field__control"
                                name="subject"
                                :disabled="form.level === ''"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                            >
                                <option value="">{{ t('authoring.new.choose') }}</option>
                                <option v-for="entry in subjects" :key="entry.subject.id" :value="entry.subject.id">
                                    {{ localizedName(locale, entry.subject.name, entry.subject.name_en) }}
                                </option>
                            </select>
                        </FormField>
                    </div>
                    <p v-if="offering && currentVersion === null" class="p-note" role="status">
                        {{ t('authoring.new.noCurriculum') }}
                    </p>
                </section>

                <template v-if="currentVersion">
                    <section class="panel-card" aria-labelledby="new-place-title">
                        <h2 id="new-place-title" class="panel-card__title">{{ t('authoring.new.place') }}</h2>
                        <fieldset class="p-choice">
                            <legend>{{ t('authoring.new.kind') }}</legend>
                            <label v-for="kind in KINDS" :key="kind">
                                <input v-model="form.kind" type="radio" name="kind" :value="kind" />
                                <span>{{ t(`lessons.kinds.${kind}`) }}</span>
                            </label>
                        </fieldset>
                        <fieldset class="p-choice">
                            <legend>{{ t('authoring.new.anchor') }}</legend>
                            <label v-for="anchor in ANCHORS" :key="anchor">
                                <input v-model="form.anchor" type="radio" name="anchor" :value="anchor" />
                                <span>{{ t(`authoring.anchors.${anchor}`) }}</span>
                            </label>
                        </fieldset>
                        <p v-if="outlineLoading" class="p-empty" role="status">
                            {{ t('authoring.new.loadingOutline') }}
                        </p>
                        <PanelAlert v-else-if="outlineError" :message="outlineError" />
                        <AnchorPicker
                            v-else
                            v-model:topic="form.topic"
                            v-model:exercise="form.exercise"
                            v-model:concepts="form.concepts"
                            :outline="outline"
                            :anchor="form.anchor"
                            :errors="errors"
                        />
                    </section>

                    <section class="panel-card" aria-labelledby="new-title-title">
                        <h2 id="new-title-title" class="panel-card__title">{{ t('authoring.new.titleSection') }}</h2>
                        <div class="authoring-grid">
                            <TextField
                                v-model="form.titleBn"
                                :label="t('authoring.fields.titleBn')"
                                path="title.bn"
                                :errors="errors"
                                lang="bn"
                                :maxlength="150"
                            />
                            <TextField
                                v-model="form.titleEn"
                                :label="t('authoring.fields.titleEn')"
                                path="title.en"
                                :errors="errors"
                                lang="en"
                                :maxlength="150"
                                optional
                            />
                        </div>
                    </section>

                    <div class="p-actions">
                        <button
                            type="submit"
                            class="btn btn--brand"
                            :disabled="busy || outline === null"
                            :aria-busy="busy ? 'true' : undefined"
                            data-testid="create-lesson"
                        >
                            {{ busy ? t('authoring.new.creating') : t('authoring.new.create') }}
                        </button>
                    </div>
                </template>
            </form>
        </LoadState>
    </PanelLayout>
</template>
