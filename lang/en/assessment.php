<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Class checks (Phase 5)
    |--------------------------------------------------------------------------
    |
    | Field names and validation messages of the teacher's question bank,
    | check builder and paper mark entry, and of the child's own checks. A
    | message a child may see never names anyone or reveals an answer.
    |
    */

    'fields' => [
        'create_key' => 'create key',
        'title' => 'title',
        'delivery' => 'delivery',
        'version' => 'version',
        'opens_on' => 'opening date',
        'closes_on' => 'closing date',
        'question_ids' => 'questions',
        'absent' => 'absent',
        'marks' => 'answers',
        'item_id' => 'question',
        'option_letter' => 'letter',
        'number' => 'number',
        'no_answer' => 'no answer',
        'request_key' => 'request key',
        'option_key' => 'answer',
        'arrangement' => 'arranged cards',
        'copy' => 'copy',
        'status' => 'status',
        'page' => 'page',
        'per_page' => 'per page',
        'topic_lineage_id' => 'topic',
        'learning_concept_id' => 'concept',
        'learning_misconception_id' => 'mistake',
        'type' => 'question type',
        'paper_only' => 'markable on paper only',
    ],

    'validation' => [
        'question_unavailable' => 'This question is no longer in the question bank. Choose another one.',
        'duplicate_lineage' => 'The same question cannot be used twice.',
        'question_not_markable' => 'A paper check can only use choice, fill-in-the-blank and number questions.',
        'window_pair' => 'Give both the opening and the closing date, or leave both empty.',
        'window_invalid' => 'The closing date must be on or after the opening date, at most :max days later.',
        'marks_incomplete' => 'Give exactly one answer for every question.',
        'item_not_in_assessment' => 'This question is not part of this check.',
        'item_voided' => 'This question was removed from the check.',
        'mark_one_answer' => 'Give one letter, one number or "no answer" — exactly one of them.',
        'letter_not_in_question' => 'This letter is not one of the answers of this question.',
        'mark_type' => 'This question takes no number; choose a letter.',
        'number_format' => 'Write a whole number, like 12.',
        'title_names_child' => 'The title must not contain a student\'s name.',
    ],

];
