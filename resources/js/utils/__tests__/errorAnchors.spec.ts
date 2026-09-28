import { describe, expect, it } from 'vitest';

import { anchorErrors, placeErrors } from '@/utils/errorAnchors';

const LESSON = { transparent: ['translations'] } as const;

function block(uid: string, spans: string[] = []) {
    return { uid, bn: { spans: spans.map((span) => ({ uid: span, text: '' })) } };
}

describe('errorAnchors', () => {
    it('keeps an error on its block when blocks move, and drops it with a removed block', () => {
        const draft = { title: { bn: '' }, variants: { primary: [block('a'), block('b'), block('c', ['s1', 's2'])] } };
        const anchored = anchorErrors(
            {
                'title.bn': 'Title required.',
                'variants.primary.2.translations.bn.alt': 'Alt required.',
                'variants.primary.2.translations.bn.spans.1.text': 'Span required.',
                'variants.primary.1': 'Block refused.',
            },
            draft,
            LESSON,
        );
        const place = () => placeErrors(anchored, draft, LESSON);

        expect(place()).toEqual({
            'title.bn': 'Title required.',
            'variants.primary.2.translations.bn.alt': 'Alt required.',
            'variants.primary.2.translations.bn.spans.1.text': 'Span required.',
            'variants.primary.1': 'Block refused.',
        });

        // Block b is removed: c moves to index 1 and b's error goes.
        draft.variants.primary.splice(1, 1);
        expect(place()).toEqual({
            'title.bn': 'Title required.',
            'variants.primary.1.translations.bn.alt': 'Alt required.',
            'variants.primary.1.translations.bn.spans.1.text': 'Span required.',
        });

        // c moves to the top and its first span is removed.
        draft.variants.primary.unshift(draft.variants.primary.pop()!);
        draft.variants.primary[0]!.bn.spans.shift();
        expect(place()).toEqual({
            'title.bn': 'Title required.',
            'variants.primary.0.translations.bn.alt': 'Alt required.',
            'variants.primary.0.translations.bn.spans.0.text': 'Span required.',
        });
    });

    it('follows chapters, topics and concepts of a curriculum outline', () => {
        const draft = {
            chapters: [
                { uid: 'c1', topics: [{ uid: 't1' }, { uid: 't2' }] },
                { uid: 'c2', topics: [{ uid: 't3' }] },
            ],
            concepts: [{ uid: 'k1' }, { uid: 'k2' }],
        };
        const anchored = anchorErrors(
            { 'chapters.0.topics.1.title.bn': 'Required.', 'concepts.1.key': 'Taken.' },
            draft,
        );

        draft.chapters.reverse();
        draft.chapters[1]!.topics.reverse();
        draft.concepts.shift();

        expect(placeErrors(anchored, draft)).toEqual({
            'chapters.1.topics.0.title.bn': 'Required.',
            'concepts.0.key': 'Taken.',
        });
    });

    it('keeps paths it cannot follow as they are', () => {
        const draft = { variants: { primary: [] } };
        const anchored = anchorErrors(
            { 'variants.primary.9.type': 'Unknown.', learning_concept_ids: 'Too many.' },
            draft,
        );

        expect(placeErrors(anchored, draft)).toEqual({
            'variants.primary.9.type': 'Unknown.',
            learning_concept_ids: 'Too many.',
        });
    });
});
