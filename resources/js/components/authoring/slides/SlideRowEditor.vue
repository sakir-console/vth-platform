<script setup lang="ts">
/**
 * One pre-made slide (D-185, D-187): its picture or animation per language
 * (English may show the Bangla one), the alt text that describes it including
 * any words in it, an optional caption, and optional narration with its
 * transcript. The narration must say everything essential the picture shows,
 * and the transcript is its exact text. Its time on screen is required
 * without Bangla narration; an animation also has its loop and still-frame
 * settings, and a new animation slide takes its time from the animation's
 * length.
 */
import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset } from '@/api/content';
import type { Locale, Variant } from '@/api/contentTypes';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { emptySlideBody, holdFor, type SlideDraft } from '../draft';
import MediaChoice from '../fields/MediaChoice.vue';
import TextField from '../fields/TextField.vue';
import SlideVisualChoice from './SlideVisualChoice.vue';

/** Paths of errors that belong to the slide as a whole rather than to one field. */
const SLIDE_LEVEL = ['', '.id', '.type', '.translations', '.translations.bn', '.translations.en'];

const props = withDefaults(
    defineProps<{
        slide: SlideDraft;
        variant: Variant;
        index: number;
        total: number;
        errors?: Record<string, string>;
    }>(),
    { errors: () => ({}) },
);
const emit = defineEmits<{ move: [delta: -1 | 1]; remove: []; english: [added: boolean] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const idPrefix = useId();

const path = computed(() => `slides.${props.variant}.${props.index}`);
const languages = computed<Locale[]>(() => (props.slide.en === null ? ['bn'] : ['bn', 'en']));
const rowErrors = computed(() =>
    SLIDE_LEVEL.map((suffix) => props.errors[`${path.value}${suffix}`]).filter(
        (message): message is string => typeof message === 'string' && message !== '',
    ),
);
const typeName = computed(() => t(`authoring.slides.types.${props.slide.type}`));
/** What the row's pictures are: a PowerPoint deck has its own row editor, so this one shows pictures or animations. */
const visualKind = computed<'image' | 'lottie'>(() => (props.slide.type === 'lottie' ? 'lottie' : 'image'));

/** A new animation slide shows for the animation's length (within 3–60 s) unless the author changes it. */
function onChosen(asset: MediaAsset, lang: Locale): void {
    if (lang === 'bn' && props.slide.id === null && props.slide.type === 'lottie') {
        const hold = holdFor(asset.duration_ms);

        if (hold !== '') {
            props.slide.hold_seconds = hold;
        }
    }
}

function toggleEnglish(): void {
    props.slide.en = props.slide.en === null ? emptySlideBody() : null;
    props.slide.same_visual = true;
    emit('english', props.slide.en !== null);
}
</script>

<template>
    <fieldset
        class="authoring-block authoring-slide"
        :class="{ 'is-invalid': rowErrors.length > 0 }"
        data-testid="slide-row"
        :data-position="index + 1"
        :data-type="slide.type"
        :data-path="path"
    >
        <legend class="authoring-block__legend">
            {{
                t('authoring.slides.legend', {
                    position: formatInteger(index + 1),
                    total: formatInteger(total),
                    type: typeName,
                })
            }}
        </legend>
        <ul v-if="rowErrors.length" class="authoring-block__errors">
            <li v-for="(message, n) in rowErrors" :key="n" class="p-field__error">{{ message }}</li>
        </ul>

        <div class="authoring-grid">
            <TextField
                v-model="slide.hold_seconds"
                :label="t('authoring.slides.hold')"
                :hint="slide.type === 'lottie' ? t('authoring.slides.holdHintLottie') : t('authoring.slides.holdHint')"
                :path="`${path}.hold_seconds`"
                :errors="errors"
                numeric
                optional
            />
            <template v-if="slide.type === 'lottie'">
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.slides.stillFrame')"
                    :hint="t('authoring.slides.stillFrameHint')"
                    :error="errors[`${path}.still_frame`] ?? ''"
                >
                    <select
                        :id="id"
                        v-model="slide.still_frame"
                        class="p-field__control"
                        :name="`${path}.still_frame`"
                        :data-path="`${path}.still_frame`"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    >
                        <option value="first">{{ t('authoring.slides.stillFirst') }}</option>
                        <option value="last">{{ t('authoring.slides.stillLast') }}</option>
                    </select>
                </FormField>
                <div class="p-field">
                    <label class="p-check">
                        <input
                            v-model="slide.loop"
                            type="checkbox"
                            :name="`${path}.loop`"
                            :data-path="`${path}.loop`"
                            :aria-describedby="`${idPrefix}-loop`"
                        />
                        <span>{{ t('authoring.slides.loop') }}</span>
                    </label>
                    <span :id="`${idPrefix}-loop`" class="p-field__hint">{{ t('authoring.slides.loopHint') }}</span>
                    <span class="p-field__error">{{ errors[`${path}.loop`] ?? '' }}</span>
                </div>
            </template>
        </div>

        <div class="authoring-check__langs">
            <fieldset
                v-for="lang in languages"
                :key="lang"
                class="authoring-lang"
                :data-path="`${path}.translations.${lang}`"
            >
                <legend class="authoring-lang__legend">{{ t(`authoring.blocks.languages.${lang}`) }}</legend>
                <label v-if="lang === 'en'" class="p-check">
                    <input v-model="slide.same_visual" type="checkbox" :name="`${path}.same_visual`" />
                    <span>{{
                        visualKind === 'image' ? t('authoring.slides.sameImage') : t('authoring.slides.sameLottie')
                    }}</span>
                </label>
                <SlideVisualChoice
                    v-if="lang === 'bn' || !slide.same_visual"
                    v-model="slide[lang]!.visual_media_id"
                    :kind="visualKind"
                    :label="visualKind === 'image' ? t('authoring.slides.image') : t('authoring.slides.lottie')"
                    :path="`${path}.translations.${lang}.visual_media_id`"
                    :alt="slide[lang]!.alt"
                    :lang="lang"
                    :loop="slide.loop"
                    :still-frame="slide.still_frame"
                    :errors="errors"
                    @chosen="onChosen($event, lang)"
                />
                <TextField
                    v-model="slide[lang]!.alt"
                    :label="t('authoring.slides.alt')"
                    :hint="t('authoring.slides.altHint')"
                    :path="`${path}.translations.${lang}.alt`"
                    :errors="errors"
                    :lang="lang"
                    :maxlength="600"
                    multiline
                />
                <TextField
                    v-model="slide[lang]!.caption"
                    :label="t('authoring.slides.caption')"
                    :hint="t('authoring.slides.captionHint')"
                    :path="`${path}.translations.${lang}.caption`"
                    :errors="errors"
                    :lang="lang"
                    :maxlength="250"
                    optional
                />
                <div class="authoring-slide__narration">
                    <MediaChoice
                        v-model="slide[lang]!.audio_media_id"
                        kind="audio"
                        :label="t('authoring.slides.narration')"
                        :path="`${path}.translations.${lang}.audio_media_id`"
                        :errors="errors"
                    />
                    <p class="p-field__hint">{{ t('authoring.slides.narrationHint') }}</p>
                </div>
                <TextField
                    v-model="slide[lang]!.transcript"
                    :label="t('authoring.slides.transcript')"
                    :hint="t('authoring.slides.transcriptHint')"
                    :path="`${path}.translations.${lang}.transcript`"
                    :errors="errors"
                    :lang="lang"
                    :maxlength="3000"
                    :optional="slide[lang]!.audio_media_id === ''"
                    multiline
                />
            </fieldset>
        </div>

        <div class="p-actions authoring-block__actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :aria-expanded="slide.en !== null ? 'true' : 'false'"
                data-action="toggle-english"
                @click="toggleEnglish"
            >
                {{ slide.en === null ? t('authoring.blocks.addEnglish') : t('authoring.blocks.removeEnglish') }}
            </button>
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="index === 0"
                data-slide-move="-1"
                :aria-label="t('authoring.slides.moveUpNamed', { position: formatInteger(index + 1) })"
                @click="emit('move', -1)"
            >
                {{ t('authoring.blocks.moveUp') }}
            </button>
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="index === total - 1"
                data-slide-move="1"
                :aria-label="t('authoring.slides.moveDownNamed', { position: formatInteger(index + 1) })"
                @click="emit('move', 1)"
            >
                {{ t('authoring.blocks.moveDown') }}
            </button>
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                data-action="remove-slide"
                :aria-label="t('authoring.slides.removeNamed', { position: formatInteger(index + 1) })"
                @click="emit('remove')"
            >
                {{ t('authoring.slides.remove') }}
            </button>
        </div>
    </fieldset>
</template>
