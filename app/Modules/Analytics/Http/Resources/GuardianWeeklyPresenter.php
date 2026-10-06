<?php

namespace App\Modules\Analytics\Http\Resources;

/**
 * GuardianWeeklySummary (§8.2): exactly the pinned keys, structured facts
 * only; the client builds the sentences from reviewed i18n templates
 * (D-219). A returning mistake carries the learner title and the home tip
 * only, an improving one the learner title only (D-228).
 */
final class GuardianWeeklyPresenter
{
    /**
     * @param  array<string, mixed>  $summary  GuardianWeeklyQuery::forChild()
     * @return array<string, mixed>
     */
    public static function present(array $summary): array
    {
        return [
            'available' => (bool) $summary['available'],
            'paused' => ['learning' => (bool) $summary['paused']['learning'], 'assessments' => (bool) $summary['paused']['assessments']],
            'learning_started' => (bool) $summary['learning_started'],
            'staff_insights' => (bool) $summary['staff_insights'],
            'week' => ['start' => $summary['week']['start'], 'end' => $summary['week']['end'], 'is_current' => (bool) $summary['week']['is_current']],
            'weeks' => array_map(fn (array $week): array => ['start' => $week['start'], 'end' => $week['end']], $summary['weeks']),
            'days' => array_map(fn (array $day): array => [
                'date' => $day['date'],
                'studied' => (bool) $day['studied'],
                'rest' => (bool) $day['rest'],
                'future' => (bool) $day['future'],
            ], $summary['days']),
            'days_studied' => (int) $summary['days_studied'],
            'quiet' => (bool) $summary['quiet'],
            'lessons_finished' => (int) $summary['lessons_finished'],
            'practice_done' => (int) $summary['practice_done'],
            'assessments_done' => (int) $summary['assessments_done'],
            'subjects' => array_map(fn (array $subject): array => [
                'subject' => $subject['subject'],
                'doing_well' => array_values(array_filter($subject['doing_well'])),
                'needs_help' => array_values(array_filter($subject['needs_help'])),
                'returning_mistakes' => array_map(fn (array $mistake): array => [
                    'learner_title' => $mistake['learner_title'],
                    'guardian_tip' => $mistake['guardian_tip'],
                    'lang' => $mistake['lang'],
                ], $subject['returning_mistakes']),
                'improving' => array_map(fn (array $mistake): array => [
                    'learner_title' => $mistake['learner_title'],
                    'lang' => $mistake['lang'],
                ], $subject['improving']),
            ], $summary['subjects']),
        ];
    }
}
