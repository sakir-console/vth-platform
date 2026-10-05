<?php

namespace App\Modules\Analytics\Support;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\AcademicLevel;
use App\Modules\Academic\Models\Subject;
use App\Modules\Assessment\Models\Assessment;
use App\Modules\Assessment\Support\AssessmentPhase;
use App\Modules\Learning\Support\LearnerClock;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * The Institute Admin's oversight of class checks (O2, spec §5.7 Assessment
 * oversight; D-212, D-214): the active session's checks that are
 * published, closed or cancelled (never drafts), newest `opens_on` first,
 * then id, paginated. Each row names the class, section, subject and the
 * creating instructor, and carries `participation` as a CountBand: the
 * children of the section now with an in-app answer or an entered paper
 * sheet, suppressed by SmallCount against the section's active enrolment,
 * and always suppressed for a section of fewer than `min_group_size`
 * children (a per-section count is never merged). No results or scores,
 * never a child id or name. A fixed number of queries per page.
 */
final class AssessmentOversightQuery
{
    public function __construct(private readonly InstituteScope $scope) {}

    /**
     * @return array{rows: list<array<string, mixed>>, page: LengthAwarePaginator<int, Assessment>|null}
     */
    public function page(string $instituteId, int $page, int $perPage): array
    {
        $session = $this->scope->session($instituteId);

        if ($session === null) {
            return ['rows' => [], 'page' => null];
        }

        $paginator = Assessment::query()
            ->where('institute_id', $instituteId)
            ->where('academic_session_id', $session->id)
            ->whereIn('status', ['published', 'closed', 'cancelled'])
            ->orderByDesc('opens_on')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
        $assessments = collect($paginator->items());

        if ($assessments->isEmpty()) {
            return ['rows' => [], 'page' => $paginator];
        }

        $today = LearnerClock::today();
        $min = (int) config('vth.analytics.min_group_size');
        $sections = DB::table('class_sections')->whereIn('id', $assessments->pluck('class_section_id')->unique()->values()->all())->pluck('name', 'id');
        $levels = AcademicLevel::query()->whereIn('id', $assessments->pluck('academic_level_id')->unique()->values()->all())->get()->keyBy('id');
        $subjects = Subject::query()->whereIn('id', $assessments->pluck('subject_id')->unique()->values()->all())->get()->keyBy('id');
        $creators = DB::table('users')->whereIn('id', $assessments->pluck('created_by_user_id')->unique()->values()->all())->pluck('display_name', 'id');
        $enrolled = [];

        foreach (DB::table('student_enrollments')
            ->whereIn('class_section_id', $sections->keys()->all())
            ->where('status', 'active')
            ->get(['class_section_id', 'student_user_id']) as $row) {
            $enrolled[(string) $row->class_section_id][(string) $row->student_user_id] = true;
        }

        $ids = $assessments->pluck('id')->all();
        $responded = [];

        foreach (DB::table('assessment_answers')->whereIn('assessment_id', $ids)->distinct()->get(['assessment_id', 'student_user_id'])
            ->concat(DB::table('assessment_paper_sheets')->whereIn('assessment_id', $ids)->where('status', 'entered')->get(['assessment_id', 'student_user_id'])) as $row) {
            $responded[(string) $row->assessment_id][(string) $row->student_user_id] = true;
        }

        $rows = $assessments->map(function (Assessment $assessment) use ($today, $min, $sections, $levels, $subjects, $creators, $enrolled, $responded): array {
            $section = $enrolled[$assessment->class_section_id] ?? [];
            $group = count($section);
            $n = count(array_intersect_key($responded[$assessment->id] ?? [], $section));
            $opensOn = $assessment->opens_on?->toDateString();
            $closesOn = $assessment->closes_on?->toDateString();
            $creator = $creators[$assessment->created_by_user_id] ?? null;

            return [
                'id' => $assessment->id,
                'title' => $assessment->title,
                'level' => AcademicPresenter::level($levels[$assessment->academic_level_id]),
                'section' => ['id' => $assessment->class_section_id, 'name' => (string) ($sections[$assessment->class_section_id] ?? '')],
                'subject' => AcademicPresenter::subject($subjects[$assessment->subject_id]),
                'delivery' => $assessment->delivery->value,
                'status' => $assessment->status->value,
                'phase' => AssessmentPhase::of($assessment->status->value, $opensOn, $closesOn, $today)->value,
                'opens_on' => $opensOn,
                'closes_on' => $closesOn,
                'item_count' => $assessment->item_count,
                'created_by' => ['display_name' => $creator === null ? null : (string) $creator],
                'participation' => $group < $min ? ['value' => null, 'suppressed' => true] : SmallCount::band($n, $group, $min),
            ];
        })->all();

        return ['rows' => $rows, 'page' => $paginator];
    }
}
