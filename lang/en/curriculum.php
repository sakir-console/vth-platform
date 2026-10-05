<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Curricula and curriculum versions (Phase 3)
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'academic_level_id' => 'class',
        'subject_id' => 'subject',
        'version' => 'version',
        'textbook_edition' => 'textbook edition',
        'textbook_title' => 'textbook title',
        'section_term' => 'section name',
        'page_count' => 'page count',
        'chapters' => 'chapters',
        'topics' => 'topics',
        'exercises' => 'exercises',
        'concepts' => 'concepts',
        'prerequisites' => 'prerequisites',
        'id' => 'id',
        'number' => 'number',
        'page_start' => 'first page',
        'page_end' => 'last page',
        'page_number' => 'page',
        'label' => 'problem label',
        'title' => 'title',
        'key' => 'concept key',
        'role' => 'concept role',
        'level_number' => 'class level',
        'name' => 'name',
        'description' => 'description',
        'relation' => 'relation',
        'concept' => 'concept',
        'requires' => 'required concept',
        'message' => 'message',
        'reason' => 'reason',
        'q' => 'search',
        'document' => 'document',
        // Phase 5 (spec §5.1).
        'misconceptions' => 'misconceptions',
        'misconception_key' => 'misconception key',
        'learner_title' => 'name for learners',
        'teacher_tip' => 'tip for teachers',
        'guardian_tip' => 'tip for guardians',
    ],

    'validation' => [
        'key_format' => 'A concept key starts with a small English letter and uses only small English letters, digits and underscores (3 to 64 characters).',
        'label_format' => 'A problem label may contain letters, digits, spaces and . - ( ) / (up to 24 characters).',
        'unknown_concept' => 'This concept is not in the concept list of this version.',
        'introduces_taught_only' => 'Only a concept taught in this class can be introduced by a topic.',
        'introduced_twice' => 'Another topic already introduces this concept.',
        'same_concept' => 'A concept cannot require itself.',
        'too_deep' => 'The document is nested too deeply.',
        'too_many_entries' => 'The document has too many entries.',
        // Phase 5 (spec §5.1).
        'misconceptions_per_concept' => 'A concept can have at most :max misconceptions.',
        'misconception_key_format' => 'A misconception key starts with a small English letter and uses only small English letters, digits and underscores (3 to 64 characters).',
    ],

];
