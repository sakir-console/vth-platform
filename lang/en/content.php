<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Lessons, lesson versions and their blocks (Phase 3)
    |--------------------------------------------------------------------------
    */

    'fields' => [
        'curriculum_id' => 'curriculum',
        'kind' => 'lesson type',
        'anchor' => 'placement',
        'curriculum_topic_id' => 'topic',
        'curriculum_exercise_id' => 'textbook problem',
        'learning_concept_ids' => 'concepts',
        'title' => 'title',
        'summary' => 'summary',
        'version' => 'version',
        'page_start' => 'first page',
        'page_end' => 'last page',
        'textbook_page' => 'textbook page',
        'estimated_minutes' => 'estimated minutes',
        'variants' => 'explanations',
        'id' => 'id',
        'type' => 'block type',
        'settings' => 'block settings',
        'decorative' => 'decorative',
        'tone' => 'callout tone',
        'image_media_id' => 'image',
        'audio_media_id' => 'audio',
        'translations' => 'languages',
        'text' => 'text',
        'spans' => 'text parts',
        'strong' => 'bold',
        'items' => 'steps',
        'problem' => 'problem',
        'steps' => 'steps',
        'answer' => 'answer',
        'alt' => 'alternative text',
        'caption' => 'caption',
        'transcript' => 'transcript',
        'message' => 'message',
        'reason' => 'reason',
        'status' => 'status',
        'sort' => 'order',
        'q' => 'search',
        'locale' => 'language',
        'document' => 'document',
    ],

    'validation' => [
        'unknown_key' => 'This field is not part of this block.',
        'type_changed' => 'The type of an existing block cannot be changed. Delete the block and add a new one.',
        'decorative_alt' => 'A decorative image has no alternative text.',
        'paragraph_too_long' => 'A paragraph can have at most :max characters in total.',
        'submitted_sort' => 'The submission order is only available for lessons in review.',
    ],

];
