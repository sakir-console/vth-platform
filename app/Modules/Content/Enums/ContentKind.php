<?php

namespace App\Modules\Content\Enums;

/**
 * A full lesson, a short primary-only refresher, a reviewed practice set for
 * one target misconception (Phase 5, D-203), or a question set of the
 * question bank (Phase 5; never shown to learners outside an assessment).
 */
enum ContentKind: string
{
    case Lesson = 'lesson';
    case Refresher = 'refresher';
    case Practice = 'practice';
    case QuestionSet = 'question_set';
}
