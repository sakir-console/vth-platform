<?php

namespace App\Modules\Learning\Support;

use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Learning\Models\LearningRun;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * The student's status of each lesson in a session class (spec §6.10),
 * derived from their `lesson` runs, plain or inside a foundation walk. The
 * first matching status wins: `passed` (any completed run passed),
 * `started` (an open usable plain run, the one the tree resumes), `read`,
 * `not_yet`, otherwise `new`. A lesson counts as finished when one of its
 * runs completed `passed` or `read` (finished()), whatever a later open run
 * shows, so the counts agree with the `lesson_finished` stars (D-193).
 */
final class LessonProgress
{
    private const RANK = ['passed' => 0, 'started' => 1, 'read' => 2, 'not_yet' => 3];

    /** @var array<string, array<string, true>> */
    private array $finished = [];

    public function __construct(private readonly OpenRuns $openRuns) {}

    /**
     * @return array<string, string> content id => status (contents without runs are absent, i.e. `new`)
     */
    public function forSessionClass(string $studentId, string $sessionClassId, ?StudentEnrollment $current = null, ?CarbonInterface $now = null): array
    {
        $statuses = [];
        $finished = [];

        foreach (DB::table('learning_runs')
            ->where('student_user_id', $studentId)
            ->where('session_class_id', $sessionClassId)
            ->where('kind', 'lesson')
            ->where('status', 'completed')
            ->groupBy('content_id', 'outcome')
            ->get(['content_id', 'outcome']) as $row) {
            self::keep($statuses, (string) $row->content_id, (string) $row->outcome);

            if (self::finishedStatus((string) $row->outcome)) {
                $finished[(string) $row->content_id] = true;
            }
        }

        $this->finished[$studentId.'|'.$sessionClassId] = $finished;

        if ($current !== null && $current->session_class_id === $sessionClassId) {
            $open = LearningRun::query()
                ->where('student_user_id', $studentId)
                ->where('session_class_id', $sessionClassId)
                ->where('kind', 'lesson')
                ->whereNull('learning_remediation_id')
                ->whereIn('status', ['explaining', 'checking'])
                ->get();
            $reasons = $this->openRuns->reasons($open, $current, $now ?? LearnerClock::now());

            foreach ($open as $run) {
                if ($reasons[$run->id] === null) {
                    self::keep($statuses, $run->content_id, 'started');
                }
            }
        }

        return $statuses;
    }

    /**
     * The contents with a completed `lesson` run (plain or walk) passed or
     * read in the session class; kept from forSessionClass() when it ran.
     *
     * @return array<string, true>
     */
    public function finished(string $studentId, string $sessionClassId): array
    {
        $key = $studentId.'|'.$sessionClassId;

        if (! isset($this->finished[$key])) {
            $this->forSessionClass($studentId, $sessionClassId);
        }

        return $this->finished[$key];
    }

    public static function finishedStatus(?string $status): bool
    {
        return $status === 'passed' || $status === 'read';
    }

    /**
     * @param  array<string, string>  $statuses
     */
    private static function keep(array &$statuses, string $contentId, string $status): void
    {
        $existing = $statuses[$contentId] ?? null;

        if ($existing === null || self::RANK[$status] < self::RANK[$existing]) {
            $statuses[$contentId] = $status;
        }
    }
}
