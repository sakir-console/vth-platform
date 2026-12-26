<script setup lang="ts">
/**
 * How one way of explaining becomes slides (D-185, D-186): made from its
 * blocks by the fixed rule (a heading starts a slide; at most three blocks,
 * one picture and one narration per slide), or a deck of ready-made slides.
 * A way of explaining is one or the other, never both, so switching when the
 * other list has content asks, in a dialog, to remove it first.
 *
 * Ready-made slides start with one button, "PowerPoint ফাইল বেছে নিন" (owner
 * decision O-16): the file becomes an interactive scene deck, one row that
 * stands alone in its way of explaining. Pictures, PDF pages, animations and
 * narration recordings stay available, one slide at a time, behind
 * "অন্যান্য ফরম্যাট". Slides are moved and removed with buttons; every change
 * is announced.
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, type RouteLocationRaw } from 'vue-router';

import type { SlideType } from '@/api/content';
import type { Locale, Variant } from '@/api/contentTypes';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import {
    type DeckSource,
    deckSlideCount,
    type DraftBlock,
    emptySlide,
    move,
    sceneSlide,
    type SlideDraft,
} from '../draft';
import SceneDeckImporter, { type ConvertedScene } from './SceneDeckImporter.vue';
import SceneRowEditor from './SceneRowEditor.vue';
import SlideImportMenu from './SlideImportMenu.vue';
import SlideRowEditor from './SlideRowEditor.vue';

const props = withDefaults(
    defineProps<{
        variant: Variant;
        slides: SlideDraft[];
        blocks: DraftBlock[];
        /** How many more slides this way of explaining may take (per-variant and per-version limits). */
        cap: number;
        /**
         * The most slides a PowerPoint deck may have here: 12 in a refresher or a practice set, where every slide of
         * a deck counts, else null (the general limit of a deck).
         */
        maxSceneSlides?: number | null;
        errors?: Record<string, string>;
        previewTo?: RouteLocationRaw | null;
    }>(),
    { maxSceneSlides: null, errors: () => ({}), previewTo: null },
);
const emit = defineEmits<{
    /** The PowerPoint deck at `path` (`slides.primary.0.translations.bn.scene`) was replaced by a new file. */
    sceneChanged: [path: string];
}>();

const source = defineModel<DeckSource>('source', { required: true });

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const groupName = useId();
const addId = useId();
const sceneTitleId = useId();
const announcement = ref('');
const pending = ref<DeckSource | null>(null);
const removing = ref<number | null>(null);
const newType = ref<SlideType>('image');

const pathOf = (index: number) => `slides.${props.variant}.${index}`;
const listError = computed(() => props.errors[`slides.${props.variant}`] ?? '');
/** A PowerPoint deck stands alone in its way of explaining: with one, no other slide can be added. */
const hasScene = computed(() => props.slides.some((slide) => slide.type === 'scene'));
/** Other formats are folded away, unless the deck already holds slides made that way. */
const otherOpen = ref(props.slides.length > 0);
const otherSummary = ref<HTMLElement | null>(null);
const removingScene = computed(() => removing.value !== null && props.slides[removing.value]?.type === 'scene');

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

/** Switching keeps the other list only while it is empty; otherwise the author confirms removing it. */
function choose(event: Event, wanted: DeckSource): void {
    if (wanted === source.value) {
        return;
    }

    const other = wanted === 'slides' ? props.blocks.length : props.slides.length;

    if (other > 0) {
        // The choice changes only once confirmed: the radios keep showing the current source.
        const radio = event.target as HTMLInputElement;
        radio.checked = false;
        const current = radio.closest('fieldset')?.querySelector<HTMLInputElement>(`input[value="${source.value}"]`);

        if (current) {
            current.checked = true;
        }

        pending.value = wanted;

        return;
    }

    source.value = wanted;
}

function confirmSwitch(): void {
    const wanted = pending.value;

    if (wanted === null) {
        return;
    }

    if (wanted === 'slides') {
        props.blocks.splice(0);
    } else {
        props.slides.splice(0);
    }

    source.value = wanted;
    pending.value = null;
    announce(t(wanted === 'slides' ? 'authoring.slides.switchedToSlides' : 'authoring.slides.switchedToBlocks'));
}

function add(): void {
    props.slides.push(emptySlide(newType.value));
    announce(
        t('authoring.slides.added', {
            position: formatInteger(props.slides.length),
            total: formatInteger(props.slides.length),
        }),
    );
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(`[data-path="${pathOf(props.slides.length - 1)}"]`)
            ?.querySelector<HTMLElement>('input, button')
            ?.focus(),
    );
}

function shift(index: number, delta: -1 | 1): void {
    const target = move(props.slides, index, delta);

    if (target === null) {
        return;
    }

    announce(
        t('authoring.slides.moved', { position: formatInteger(target + 1), total: formatInteger(props.slides.length) }),
    );
    void nextTick(() => {
        const row = document.querySelector<HTMLElement>(`[data-path="${pathOf(target)}"]`);
        const own = row?.querySelector<HTMLButtonElement>(`[data-slide-move="${delta}"]`);
        const other = row?.querySelector<HTMLButtonElement>(`[data-slide-move="${-delta}"]`);
        (own && !own.disabled ? own : other)?.focus();
    });
}

function confirmRemove(): void {
    const index = removing.value;

    if (index === null) {
        return;
    }

    const scene = props.slides[index]?.type === 'scene';

    props.slides.splice(index, 1);
    removing.value = null;
    announce(
        scene ? t('authoring.scene.removed') : t('authoring.slides.removed', { position: formatInteger(index + 1) }),
    );
    void nextTick(() => {
        // The empty deck offers the PowerPoint button; a deck of other slides offers its "add slide" button.
        const next = scene
            ? document.querySelector<HTMLElement>(`[data-path="${pathOf(0)}.translations.bn.scene"]`)
            : otherOpen.value
              ? document.getElementById(addId)
              : otherSummary.value;
        next?.focus();
    });
}

/** The first file of an empty deck: the converted scene becomes the deck's one row, and focus goes to it. */
function onSceneChosen(result: ConvertedScene): void {
    props.slides.push(sceneSlide(result.scene, result.notes));
    emit('sceneChanged', `${pathOf(props.slides.length - 1)}.translations.bn.scene`);
    announce(t('authoring.scene.added', { count: formatInteger(result.scene.slides.length) }));
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(`[data-path="${pathOf(props.slides.length - 1)}.translations.bn.scene"]`)
            ?.focus(),
    );
}

function onSceneReplaced(index: number, lang: Locale, count: number): void {
    emit('sceneChanged', `${pathOf(index)}.translations.${lang}.scene`);
    announce(
        t('authoring.scene.replaced', {
            language: t(`authoring.blocks.languages.${lang}`),
            count: formatInteger(count),
        }),
    );
}

function onEnglish(index: number, added: boolean): void {
    const scene = props.slides[index]?.type === 'scene';

    announce(
        t(
            scene
                ? added
                    ? 'authoring.scene.englishAdded'
                    : 'authoring.scene.englishRemoved'
                : added
                  ? 'authoring.slides.englishAdded'
                  : 'authoring.slides.englishRemoved',
            { position: formatInteger(index + 1) },
        ),
    );
}
</script>

<template>
    <div class="authoring-deck" data-testid="slide-deck-editor" :data-variant="variant" :data-source="source">
        <p class="sr-only" aria-live="polite" data-testid="slide-announcement">{{ announcement }}</p>
        <fieldset class="p-choice authoring-deck__source" data-testid="slide-source">
            <legend>{{ t('authoring.slides.source') }}</legend>
            <label>
                <input
                    type="radio"
                    :name="groupName"
                    value="blocks"
                    :checked="source === 'blocks'"
                    @change="choose($event, 'blocks')"
                />
                <span>{{ t('authoring.slides.fromBlocks') }}</span>
            </label>
            <label>
                <input
                    type="radio"
                    :name="groupName"
                    value="slides"
                    :checked="source === 'slides'"
                    @change="choose($event, 'slides')"
                />
                <span>{{ t('authoring.slides.premade') }}</span>
            </label>
        </fieldset>

        <div v-if="source === 'blocks'" class="authoring-deck__rule">
            <p class="p-note">{{ t('authoring.slides.blocksRule') }}</p>
            <RouterLink v-if="previewTo" class="authoring-deck__preview" :to="previewTo">
                {{ t('authoring.slides.previewAsSlides') }}
            </RouterLink>
        </div>

        <div v-else class="authoring-deck__slides" :data-path="`slides.${variant}`">
            <p class="p-note">{{ t('authoring.slides.premadeLede') }}</p>
            <p v-if="listError" class="p-field__error">{{ listError }}</p>
            <p v-if="slides.length === 0" class="p-empty">{{ t('authoring.slides.empty') }}</p>

            <section
                v-if="slides.length === 0"
                class="authoring-deck__scene"
                :aria-labelledby="sceneTitleId"
                data-testid="scene-start"
            >
                <h3 :id="sceneTitleId" class="authoring-slide-import__title">{{ t('authoring.scene.title') }}</h3>
                <SceneDeckImporter
                    lang="bn"
                    :scene="null"
                    :path="`slides.${variant}.0.translations.bn.scene`"
                    :errors="errors"
                    :max-slides="maxSceneSlides"
                    @converted="onSceneChosen"
                />
            </section>

            <template v-for="(slide, index) in slides" :key="slide.uid">
                <SceneRowEditor
                    v-if="slide.type === 'scene'"
                    :slide="slide"
                    :variant="variant"
                    :index="index"
                    :errors="errors"
                    :max-slides="maxSceneSlides"
                    @remove="removing = index"
                    @english="onEnglish(index, $event)"
                    @converted="(lang, count) => onSceneReplaced(index, lang, count)"
                />
                <SlideRowEditor
                    v-else
                    :slide="slide"
                    :variant="variant"
                    :index="index"
                    :total="slides.length"
                    :errors="errors"
                    @move="shift(index, $event)"
                    @remove="removing = index"
                    @english="onEnglish(index, $event)"
                />
            </template>

            <p v-if="hasScene" class="p-note" data-testid="scene-alone">{{ t('authoring.scene.alone') }}</p>
            <template v-else>
                <p v-if="slides.length > 0" class="p-note" data-testid="scene-needs-empty">
                    {{ t('authoring.scene.needsEmptyDeck') }}
                </p>
                <details
                    class="authoring-other"
                    :open="otherOpen"
                    data-testid="other-formats"
                    @toggle="otherOpen = ($event.target as HTMLDetailsElement).open"
                >
                    <summary ref="otherSummary" class="authoring-other__summary">
                        {{ t('authoring.slides.otherFormats') }}
                    </summary>
                    <p class="p-field__hint">{{ t('authoring.slides.otherFormatsHint') }}</p>
                    <div class="authoring-add">
                        <div class="p-field">
                            <label class="p-field__label" :for="`${addId}-type`">{{
                                t('authoring.slides.addType')
                            }}</label>
                            <select :id="`${addId}-type`" v-model="newType" class="p-field__control" name="slide_type">
                                <option value="image">{{ t('authoring.slides.types.image') }}</option>
                                <option value="lottie">{{ t('authoring.slides.types.lottie') }}</option>
                            </select>
                        </div>
                        <button
                            :id="addId"
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :disabled="cap <= 0"
                            data-action="add-slide"
                            @click="add"
                        >
                            {{ t('authoring.slides.add') }}
                        </button>
                    </div>

                    <SlideImportMenu :slides="slides" :cap="cap" />
                </details>
            </template>
        </div>

        <ConfirmDialog
            :open="pending !== null"
            :title="pending === 'slides' ? t('authoring.slides.toSlidesTitle') : t('authoring.slides.toBlocksTitle')"
            :text="
                pending === 'slides'
                    ? t('authoring.slides.toSlidesText', { count: formatInteger(blocks.length) })
                    : t('authoring.slides.toBlocksText', { count: formatInteger(deckSlideCount(slides)) })
            "
            :confirm-label="
                pending === 'slides' ? t('authoring.slides.removeBlocks') : t('authoring.slides.removeSlides')
            "
            danger
            @close="pending = null"
            @confirm="confirmSwitch"
        />
        <ConfirmDialog
            :open="removing !== null"
            :title="removingScene ? t('authoring.scene.removeTitle') : t('authoring.slides.removeTitle')"
            :text="
                removing === null
                    ? ''
                    : removingScene
                      ? t('authoring.scene.removeText')
                      : t('authoring.slides.removeText', { position: formatInteger(removing + 1) })
            "
            :confirm-label="removingScene ? t('authoring.scene.remove') : t('authoring.slides.remove')"
            danger
            @close="removing = null"
            @confirm="confirmRemove"
        />
    </div>
</template>
