import { describe, expect, it } from 'vitest';
import { reactive } from 'vue';

import CurriculumDocumentEditor from '@/components/curriculum/CurriculumDocumentEditor.vue';
import { draftFromVersion, emptyTopic, problemFieldPaths } from '@/components/curriculum/draft';
import {
    CHAPTER_NODE_ID,
    CONCEPT_MULTIPLY_ID,
    CONCEPT_TABLES_ID,
    EXERCISE_NODE_ID,
    makeVersionDetail,
    TOPIC_NODE_ID,
    TOPIC_NODE_TWO_ID,
} from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

describe('problemFieldPaths', () => {
    const version = makeVersionDetail();

    it('names the field each submit problem is about, at the row it names', () => {
        const draft = draftFromVersion(version);
        const paths = (problem: Parameters<typeof problemFieldPaths>[0]) => problemFieldPaths(problem, version, draft);

        expect(paths({ code: 'textbook_title_missing' })).toEqual(['textbook_title.bn']);
        expect(paths({ code: 'english_incomplete' })).toEqual(['textbook_title.en']);
        expect(paths({ code: 'chapter_title_missing', chapter_id: CHAPTER_NODE_ID })).toEqual(['chapters.0.title.bn']);
        expect(paths({ code: 'topic_title_missing', topic_id: TOPIC_NODE_TWO_ID })).toEqual([
            'chapters.0.topics.1.title.bn',
        ]);
        expect(paths({ code: 'english_incomplete', topic_id: TOPIC_NODE_ID })).toEqual([
            'chapters.0.topics.0.title.en',
        ]);
        expect(paths({ code: 'topic_pages_missing', topic_id: TOPIC_NODE_ID })).toEqual([
            'chapters.0.topics.0.page_start',
            'chapters.0.topics.0.page_end',
        ]);
        expect(paths({ code: 'pages_beyond_page_count', chapter_id: CHAPTER_NODE_ID })).toEqual([
            'chapters.0.page_end',
        ]);
        expect(paths({ code: 'topic_without_concepts', topic_id: TOPIC_NODE_TWO_ID })).toEqual([
            'chapters.0.topics.1.concepts',
        ]);
        expect(paths({ code: 'exercise_outside_topic', exercise_id: EXERCISE_NODE_ID })).toEqual([
            'chapters.0.topics.0.exercises.0.page_number',
        ]);
        // Concepts are found through their key: the draft does not keep the concept id.
        expect(paths({ code: 'concept_name_missing', learning_concept_id: CONCEPT_TABLES_ID })).toEqual([
            'concepts.1.name.bn',
        ]);
        expect(paths({ code: 'english_incomplete', learning_concept_id: CONCEPT_MULTIPLY_ID })).toEqual([
            'concepts.0.name.en',
        ]);
        expect(paths({ code: 'foundation_level_missing', learning_concept_id: CONCEPT_TABLES_ID })).toEqual([
            'concepts.1.level_number',
        ]);
    });

    it('names no field for a problem about the whole version or a row that is gone', () => {
        const draft = draftFromVersion(version);

        expect(problemFieldPaths({ code: 'no_chapters' }, version, draft)).toEqual([]);
        expect(problemFieldPaths({ code: 'no_taught_concepts' }, version, draft)).toEqual([]);
        draft.chapters[0]!.topics.splice(1, 1);
        expect(problemFieldPaths({ code: 'topic_title_missing', topic_id: TOPIC_NODE_TWO_ID }, version, draft)).toEqual(
            [],
        );
        expect(problemFieldPaths({ code: 'english_incomplete', topic_id: TOPIC_NODE_TWO_ID }, version, draft)).toEqual(
            [],
        );
    });
});

describe('CurriculumDocumentEditor submit problems', () => {
    it('marks the problem field invalid with the problem as its linked error, without a save error summary', async () => {
        const draft = reactive(draftFromVersion(makeVersionDetail()));
        const { wrapper } = mountWithApp(CurriculumDocumentEditor, {
            locale: 'en',
            props: { draft, problems: { 'chapters.0.topics.1.title.bn': 'A topic has no Bangla title.' } },
        });
        const titles = wrapper.findAll('input[name="topic_title_bn"]');
        const missing = titles[1]!;

        expect(missing.attributes('aria-invalid')).toBe('true');
        const errorId = missing.attributes('aria-describedby')!.split(' ').at(-1)!;
        expect(wrapper.get(`#${errorId}`).text()).toBe('A topic has no Bangla title.');
        expect(titles[0]!.attributes('aria-invalid')).toBeUndefined();
        // The problem list already counts it; the save error summary stays for save errors.
        expect(wrapper.find('.panel-alert').exists()).toBe(false);

        // The mark follows its topic when a topic is added before it.
        draft.chapters[0]!.topics.unshift(emptyTopic());
        await wrapper.vm.$nextTick();
        const moved = wrapper.findAll('input[name="topic_title_bn"]');
        expect(moved[2]!.attributes('aria-invalid')).toBe('true');
        expect(moved[1]!.attributes('aria-invalid')).toBeUndefined();

        // A save error at the same field wins.
        await wrapper.setProps({ errors: { 'chapters.0.topics.2.title.bn': 'Too long.' } });
        const errorOf = (input: (typeof moved)[number]) =>
            wrapper.get(`#${input.attributes('aria-describedby')!.split(' ').at(-1)!}`).text();
        expect(errorOf(wrapper.findAll('input[name="topic_title_bn"]')[2]!)).toBe('Too long.');
    });
});
