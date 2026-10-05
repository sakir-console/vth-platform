/**
 * Where a server error points, in words: the document path
 * `variants.primary.3.translations.bn.alt` becomes
 * "Main explanation · Block 4 · Bangla · Alternative text". Only allow-listed
 * field names are translated; anything else is described by the nearest
 * known part, never shown as a raw path.
 */
import { VARIANTS, type Variant } from '@/api/contentTypes';

type Translate = (key: string, values?: Record<string, unknown>) => string;

/** Document fields with a label under `authoring.paths`. */
const FIELDS = new Set([
    'title',
    'summary',
    'curriculum_topic_id',
    'curriculum_exercise_id',
    'learning_concept_ids',
    'page_start',
    'page_end',
    'estimated_minutes',
    'variants',
    'document',
    'text',
    'spans',
    'items',
    'problem',
    'steps',
    'answer',
    'alt',
    'caption',
    'transcript',
    'audio_media_id',
    'image_media_id',
    'settings',
    'decorative',
    'tone',
    'type',
    'id',
    'strong',
    // Phase 4: check questions and pre-made slides.
    'check_questions',
    'prompt',
    'explanation',
    'hint',
    'options',
    'is_correct',
    'feedback',
    'match_text',
    'number_answer',
    'learning_concept_id',
    'slides',
    'hold_seconds',
    'loop',
    'still_frame',
    'visual_media_id',
    // Phase 5: wrong-answer links and the practice target.
    'learning_misconception_id',
    'wrong_numbers',
    'value',
    'practice_target',
]);

const isIndex = (part: string | undefined): part is string => part !== undefined && /^\d+$/.test(part);
const isLocale = (part: string | undefined): part is 'bn' | 'en' => part === 'bn' || part === 'en';

export function describePath(path: string, t: Translate, formatInteger: (value: number) => string): string {
    const parts = path.split('.');
    const words: string[] = [];
    let rest = parts;

    const position = (part: string) => formatInteger(Number(part) + 1);

    if ((parts[0] === 'variants' || parts[0] === 'slides') && VARIANTS.includes(parts[1] as Variant)) {
        words.push(t(`lessons.variants.${parts[1]}`));
        rest = parts.slice(2);

        if (isIndex(rest[0])) {
            const key = parts[0] === 'slides' ? 'authoring.paths.slide' : 'authoring.paths.block';
            words.push(t(key, { position: position(rest[0]) }));
            rest = rest.slice(1);
        } else if (parts[0] === 'slides' && rest.length === 0) {
            words.push(t('authoring.paths.slides'));
        }

        if (rest[0] === 'translations') {
            rest = rest.slice(1);
        }
    } else if (parts[0] === 'check_questions') {
        // check_questions.2.options.1.translations.en.feedback: "Check questions · Question 3 · Option 2 · …"
        words.push(t('authoring.paths.check_questions'));
        rest = parts.slice(1);

        if (isIndex(rest[0])) {
            words.push(t('authoring.paths.question', { position: position(rest[0]) }));
            rest = rest.slice(1);
        }

        if ((rest[0] === 'options' || rest[0] === 'items') && isIndex(rest[1])) {
            const key = rest[0] === 'options' ? 'authoring.paths.option' : 'authoring.paths.checkItem';
            words.push(t(key, { position: position(rest[1]) }));
            rest = rest.slice(2);
        } else if (rest[0] === 'options' || rest[0] === 'items') {
            words.push(t(rest[0] === 'options' ? 'authoring.paths.options' : 'authoring.paths.checkItems'));
            rest = rest.slice(1);
        }

        if (rest[0] === 'translations') {
            rest = rest.slice(1);
        }
    }

    for (const part of rest) {
        if (isLocale(part)) {
            words.push(t(`authoring.blocks.languages.${part}`));
        } else if (isIndex(part)) {
            words.push(t('authoring.paths.entry', { position: formatInteger(Number(part) + 1) }));
        } else if (FIELDS.has(part)) {
            words.push(t(`authoring.paths.${part}`));
        }
    }

    return words.length > 0 ? words.join(' · ') : t('authoring.paths.document');
}
