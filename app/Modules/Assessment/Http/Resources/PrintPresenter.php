<?php

namespace App\Modules\Assessment\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\InstructorAssignment;
use App\Modules\Assessment\Enums\PrintCopy;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\PrintableAssessment;

/**
 * The printable pages (spec §8.1 PrintableAssessment and PracticeSheet):
 * the question paper or answer key of a class check with its class, level,
 * section and subject, and the practice sheet of a misconception. No child
 * data on either.
 */
final class PrintPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function assessment(InstructorAssignment $assignment, Assessment $assessment, PrintCopy $copy, string $locale): array
    {
        $assignment->loadMissing(['section', 'sessionClass.level', 'classSubject.subject']);

        return [
            'copy' => $copy->value,
            'assessment' => [
                'id' => $assessment->id,
                'title' => $assessment->title,
                'delivery' => $assessment->delivery->value,
                'opens_on' => $assessment->opens_on?->toDateString(),
            ],
            'class' => [
                'level' => AcademicPresenter::level($assignment->sessionClass->level),
                'section' => ['name' => $assignment->section->name],
                'subject' => AcademicPresenter::subject($assignment->classSubject->subject),
            ],
            'items' => PrintableAssessment::items($assessment, $copy === PrintCopy::Key, $locale),
        ];
    }

    /**
     * @param  array{misconception: array<string, mixed>, content: array<string, mixed>, questions: list<array<string, mixed>>}  $sheet
     * @return array<string, mixed>
     */
    public static function practiceSheet(array $sheet): array
    {
        return [
            'misconception' => $sheet['misconception'],
            'content' => $sheet['content'],
            'questions' => $sheet['questions'],
        ];
    }
}
