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
]);

const isIndex = (part: string | undefined): part is string => part !== undefined && /^\d+$/.test(part);
const isLocale = (part: string | undefined): part is 'bn' | 'en' => part === 'bn' || part === 'en';

export function describePath(path: string, t: Translate, formatInteger: (value: number) => string): string {
    const parts = path.split('.');
    const words: string[] = [];
    let rest = parts;

    if (parts[0] === 'variants' && VARIANTS.includes(parts[1] as Variant)) {
        words.push(t(`lessons.variants.${parts[1]}`));
        rest = parts.slice(2);

        if (isIndex(rest[0])) {
            words.push(t('authoring.paths.block', { position: formatInteger(Number(rest[0]) + 1) }));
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
