<script setup lang="ts">
/**
 * A lesson version as learners will see it, rendered by the library's
 * `LessonView`, in Bangla or English, followed by its check questions with
 * their answers (`CheckPreview`). The API answers in Bangla when the version
 * is not complete in English (§5.10), and says which languages it has. Media
 * come from the studio's own media route. "স্লাইড হিসেবে দেখুন" plays each way
 * of explaining in the learners' slide player instead (Phase 4 D-173): made
 * from blocks by the fixed rule, or its ready-made slides. A reviewer sees
 * the review checklist above the version's review actions; it is a reminder
 * and is recorded nowhere.
 */
import '@css/panel/authoring.css';

import { computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import { type Locale, type Variant, VARIANTS } from '@/api/contentTypes';
import SceneDeckStrip from '@/components/authoring/slides/SceneDeckStrip.vue';
import CheckPreview from '@/components/lesson/CheckPreview.vue';
import LessonView from '@/components/lesson/LessonView.vue';
import VariantTabs from '@/components/lesson/VariantTabs.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import SlidePlayer from '@/components/slides/SlidePlayer.vue';
import type { PlayMode } from '@/components/slides/useSlidePlayback';
import WorkflowBar, { type StudioTransition, type TransitionInput } from '@/components/studio/WorkflowBar.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { isConflict } from '@/utils/studio';

const LOCALES: readonly Locale[] = ['bn', 'en'];
const CHECKLIST = ['feedback', 'examples', 'narration', 'alt', 'flashing', 'smooth'] as const;

const { t, locale } = useI18n();
const route = useRoute();
const api = useContentApi();
const auth = useAuthStore();
const nav = useAdminNav();
const legendId = useId();
const tabsId = useId();

const versionId = computed(() => String(route.params.contentVersionId));
const requested = ref<Locale>(locale.value === 'en' ? 'en' : 'bn');
const asSlides = ref(route.query.view === 'slides');
const selected = ref<Variant>('primary');
const mode = ref<PlayMode | null>(null);
const notice = ref('');
const failure = ref('');

const scope = useRouteScope('contentVersionId');
const { data, loading, error, run } = useLoader((signal) => api.preview(versionId.value, requested.value, signal), {
    scope,
});

const canReview = computed(() => auth.hasPlatformPermission('platform.content.review'));
/** The version's review actions, for reviewers; the preview works without them. */
const review = useLoader((signal) => (canReview.value ? api.version(versionId.value, signal) : Promise.resolve(null)), {
    scope,
});

const title = computed(() =>
    data.value ? t('authoring.preview.title', { title: data.value.title }) : t('authoring.preview.loading'),
);
/**
 * English was asked for but the version is only complete in Bangla. When the
 * interface is in English, `LessonView` already says so; this covers a
 * Bangla interface, where it would stay silent.
 */
const onlyBangla = computed(
    () =>
        data.value !== null &&
        requested.value === 'en' &&
        data.value.locale !== 'en' &&
        data.value.locale === locale.value,
);

/** Every way of explaining that has a deck, in the fixed order. */
const decks = computed(() =>
    [...(data.value?.variants ?? [])]
        .filter((entry) => (entry.deck?.slides.length ?? 0) > 0)
        .sort((a, b) => VARIANTS.indexOf(a.variant) - VARIANTS.indexOf(b.variant)),
);
const current = computed(() => decks.value.find((entry) => entry.variant === selected.value) ?? decks.value[0] ?? null);

watch(decks, (entries) => {
    if (!entries.some((entry) => entry.variant === selected.value)) {
        selected.value = entries[0]?.variant ?? 'primary';
    }
});

const reviewActions = computed(() => {
    const actions = review.data.value?.allowed_actions;

    return actions ? { publish: actions.publish, request_changes: actions.request_changes } : null;
});
const showChecklist = computed(() => canReview.value && reviewActions.value !== null);

function choose(value: Locale): void {
    if (value !== requested.value) {
        requested.value = value;
        void run();
    }
}

async function transition(action: StudioTransition, input: TransitionInput): Promise<void> {
    const version = review.data.value;

    if (version === null) {
        return;
    }

    notice.value = '';
    failure.value = '';

    try {
        review.data.value =
            action === 'publish'
                ? await api.publish(version.id, version.version)
                : await api.requestChanges(version.id, version.version, input.message ?? '');
        notice.value = t(action === 'publish' ? 'authoring.version.published' : 'authoring.version.changesRequested');
    } catch (reason) {
        if (isConflict(reason)) {
            failure.value = t('studio.changedElsewhere');
            void review.run();

            return;
        }

        throw reason;
    }
}

onMounted(() => {
    void run();
    void review.run();
});
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="t('admin.navLabelContent')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'admin-content-version', params: { contentVersionId: versionId } }"
                >{{ t('authoring.preview.back') }}</RouterLink
            >
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />
        <PanelAlert v-if="failure" :message="failure" />

        <!-- The card gives the spacing; the fieldset inside it keeps the plain choice-group layout. -->
        <div class="panel-card authoring-preview-options">
            <fieldset class="p-choice" :aria-labelledby="legendId" data-testid="preview-locale">
                <legend :id="legendId">{{ t('authoring.preview.language') }}</legend>
                <label v-for="entry in LOCALES" :key="entry">
                    <input
                        type="radio"
                        name="preview-locale"
                        :value="entry"
                        :checked="requested === entry"
                        @change="choose(entry)"
                    />
                    <span>{{ t(`lessons.languages.${entry}`) }}</span>
                </label>
            </fieldset>
            <button
                type="button"
                class="btn btn--ghost btn--sm authoring-preview-switch"
                :aria-pressed="asSlides ? 'true' : 'false'"
                data-testid="preview-as-slides"
                @click="asSlides = !asSlides"
            >
                {{ t('lessons.preview.asSlides') }}
            </button>
        </div>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="onlyBangla" class="p-note" role="status">{{ t('authoring.preview.onlyBangla') }}</p>
                <section
                    v-if="asSlides"
                    class="panel-card authoring-preview-slides"
                    aria-labelledby="preview-slides-title"
                    data-testid="preview-slides"
                >
                    <h2 id="preview-slides-title" class="panel-card__title">
                        {{ t('lessons.preview.slidesTitle') }}
                    </h2>
                    <p class="panel-card__lede">{{ t('lessons.preview.slidesLede') }}</p>
                    <p v-if="current === null" class="p-empty">{{ t('lessons.view.empty') }}</p>
                    <template v-else>
                        <VariantTabs
                            v-if="decks.length > 1"
                            v-model="selected"
                            :variants="decks.map((entry) => entry.variant)"
                            :id-prefix="tabsId"
                        />
                        <div
                            :id="`${tabsId}-panel-${current.variant}`"
                            :role="decks.length > 1 ? 'tabpanel' : undefined"
                            :aria-labelledby="decks.length > 1 ? `${tabsId}-tab-${current.variant}` : undefined"
                            :aria-label="decks.length > 1 ? undefined : t(`lessons.variants.${current.variant}`)"
                        >
                            <p class="p-note">
                                {{
                                    current.deck.source === 'slides'
                                        ? t('slides.deck.premade')
                                        : t('slides.deck.generated')
                                }}
                            </p>
                            <SlidePlayer
                                :key="`${current.variant}-${data.locale}`"
                                :variant="current"
                                :lang="data.locale"
                                :mode="mode"
                                @update:mode="mode = $event"
                            />
                            <template v-for="slide in current.deck.slides" :key="slide.key">
                                <SceneDeckStrip
                                    v-if="slide.kind === 'scene'"
                                    :scene="slide.scene"
                                    :lang="data.locale"
                                    :url-of="(id: string) => slide.scene.media[id]?.url ?? null"
                                />
                            </template>
                        </div>
                    </template>
                </section>
                <LessonView v-else :delivery="data" />
                <CheckPreview
                    :questions="data.check_questions ?? []"
                    :lang="data.locale"
                    :practice-target="data.practice_target ?? null"
                />
            </template>
        </LoadState>

        <section
            v-if="showChecklist"
            class="panel-card authoring-checklist"
            aria-labelledby="review-checklist-title"
            data-testid="review-checklist"
        >
            <h2 id="review-checklist-title" class="panel-card__title">
                {{ t('authoring.preview.checklist.title') }}
            </h2>
            <p class="panel-card__lede">{{ t('authoring.preview.checklist.lede') }}</p>
            <ol class="authoring-checklist__list">
                <li v-for="item in CHECKLIST" :key="item">{{ t(`authoring.preview.checklist.${item}`) }}</li>
            </ol>
        </section>
        <WorkflowBar
            v-if="review.data.value && reviewActions"
            :actions="reviewActions"
            :status="review.data.value.status"
            :is-own="review.data.value.is_own"
            :run="transition"
        />
    </PanelLayout>
</template>
