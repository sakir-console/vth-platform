/**
 * Shared Phase 3 contract types (spec §7), with snake_case keys exactly as the
 * PHP presenters emit them. Curriculum, content, library and staff api files
 * import their common types from here.
 */
import type { AcademicLevel, Subject } from './academics';
export type { Paginated } from './institutes'; // data + meta, matching PageResponse (§6.1)
export type Locale = 'bn' | 'en';
export interface ParagraphSpan {
    text: string;
    strong: boolean;
}
export interface LocalizedText {
    bn: string | null;
    en: string | null;
}
export interface StaffRef {
    id: string;
    display_name: string | null;
}
export type Variant = 'primary' | 'simpler_words' | 'drawing' | 'real_life' | 'small_steps';
export const VARIANTS: readonly Variant[] = ['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'];
export type BlockType = 'heading' | 'paragraph' | 'steps' | 'example' | 'image' | 'audio' | 'callout';
export type CalloutTone = 'tip' | 'remember' | 'real_life' | 'careful';
export type SectionTerm = 'chapter' | 'unit' | 'lesson';
export type ConceptRole = 'taught' | 'foundation';
export type TopicConceptRelation = 'introduces' | 'practises';
export type ContentKind = 'lesson' | 'refresher' | 'practice' | 'question_set';
export type ContentAnchor = 'topic' | 'concept';
export type MediaKind = 'image' | 'audio' | 'lottie';
export interface CurriculumRef {
    id: string;
    level: AcademicLevel;
    subject: Subject;
}
export interface Problem {
    code: string;
    chapter_id?: string;
    topic_id?: string;
    exercise_id?: string;
    learning_concept_id?: string;
    variant?: Variant;
    block_id?: string;
    locale?: Locale;
    check_question_id?: string;
    check_option_id?: string;
    check_item_id?: string;
    slide_id?: string;
    learning_misconception_id?: string;
}
export interface VersionEvent {
    id: string;
    event: string;
    from_status: string | null;
    to_status: string | null;
    actor: StaffRef;
    message: string | null;
    occurred_at: string;
}
export interface History {
    entries: VersionEvent[];
    total: number;
} // newest first, ≤ 10
