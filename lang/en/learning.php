<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Learning and progress (Phase 4)
    |--------------------------------------------------------------------------
    |
    | Field names and validation messages of the student's own lessons,
    | check questions and earlier-step practice.
    |
    */

    'fields' => [
        'request_key' => 'request key',
        'round_number' => 'question round',
        'from_variant' => 'explanation',
        'block_lineage_id' => 'lesson part',
        'run_question_id' => 'question',
        'option_key' => 'answer',
        'number' => 'number',
        'arrangement' => 'cards',
        'learning_concept_id' => 'concept',
        'textbook_page' => 'textbook page',
        // Phase 5 (P1, spec §7.4).
        'learning_misconception_id' => 'practice topic',
    ],

    'validation' => [
        'number_format' => 'Write a whole number, like 12.',
        'option_not_in_question' => 'Choose one of the answers of this question.',
        'question_not_in_round' => 'This question is not in the current round.',
        'block_not_in_variant' => 'This part is not in the explanation shown.',
        'concept_not_in_class' => 'This concept is not in your class curriculum.',
        'arrangement_invalid' => 'Use every card once.',
        // Phase 5 (P1, spec §5.5 step 4).
        'misconception_not_in_class' => 'This practice is not in your class curriculum.',
    ],

];
