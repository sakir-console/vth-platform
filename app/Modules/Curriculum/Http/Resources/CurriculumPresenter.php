<?php

namespace App\Modules\Curriculum\Http\Resources;

use App\Modules\Academic\Http\Resources\AcademicPresenter;
use App\Modules\Academic\Models\AcademicLevel;
use App\Modules\Curriculum\Contracts\ReportsCurriculumUsage;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\Curriculum;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\CurriculumVersionEvent;
use App\Modules\Curriculum\Models\LearningConcept;
use App\Modules\Curriculum\Support\CurriculumOutline;
use App\Modules\Curriculum\Support\CurriculumProblems;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The curriculum shapes of the pinned API contract (spec §7): offerings,
 * curriculum detail, version summary and detail, version events and
 * registry rows. Staff views always carry both locales ({bn, en}).
 * allowed_actions and is_own are derived for the viewer; they are hints for
 * the Studio, never authorization.
 *
 * Phase 5 (spec §7.3, §8.4): every CurriculumVersionDetail carries its
 * misconception catalogue (VersionMisconception, position order).
 */
final class CurriculumPresenter
{
    public const HISTORY_ENTRIES = 10;

    public const VERSIONS = 50;

    /**
     * Every active catalog offering with its curriculum, if any.
     *
     * @return list<array<string, mixed>>
     */
    public static function offerings(User $viewer): array
    {
        $canAuthor = self::can($viewer, PermissionKey::PlatformCurriculumAuthor);
        $curricula = Curriculum::query()
            ->with(['currentVersion.translations', 'currentVersion.author', 'openVersion.translations', 'openVersion.author'])
            ->get()
            ->keyBy(fn (Curriculum $curriculum): string => $curriculum->academic_level_id.'|'.$curriculum->subject_id);

        $rows = [];

        foreach (AcademicLevel::query()->where('status', 'active')->orderBy('sort_order')->with('subjects')->get() as $level) {
            foreach ($level->subjects->where('status', 'active') as $subject) {
                $curriculum = $curricula->get($level->id.'|'.$subject->id);
                $rows[] = [
                    'level' => AcademicPresenter::level($level),
                    'subject' => AcademicPresenter::subject($subject),
                    'curriculum' => $curriculum === null ? null : [
                        'id' => $curriculum->id,
                        'current_version' => self::maybeSummary($curriculum->currentVersion, $viewer),
                        'open_version' => self::maybeSummary($curriculum->openVersion, $viewer),
                    ],
                    'allowed_actions' => ['create_curriculum' => $canAuthor && $curriculum === null],
                ];
            }
        }

        return $rows;
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(Curriculum $curriculum, User $viewer): array
    {
        $versions = CurriculumVersion::query()
            ->where('curriculum_id', $curriculum->id)
            ->with(['translations', 'author'])
            ->orderByDesc('version_number')
            ->limit(self::VERSIONS)
            ->get();
        $current = CurriculumVersion::query()->where('curriculum_id', $curriculum->id)->where('status', CurriculumVersionStatus::Published)->with(['translations', 'author'])->first();
        $open = CurriculumVersion::query()->where('curriculum_id', $curriculum->id)
            ->whereIn('status', [CurriculumVersionStatus::Draft->value, CurriculumVersionStatus::InReview->value])
            ->with(['translations', 'author'])
            ->first();

        return [
            ...self::ref($curriculum),
            'current_version' => self::maybeSummary($current, $viewer),
            'open_version' => self::maybeSummary($open, $viewer),
            'versions' => $versions->map(fn (CurriculumVersion $version): array => self::summary($version, $viewer))->values()->all(),
            'allowed_actions' => ['create_version' => self::can($viewer, PermissionKey::PlatformCurriculumAuthor) && $open === null],
        ];
    }

    /**
     * @return array{id: string, level: array<string, mixed>, subject: array<string, mixed>}
     */
    public static function ref(Curriculum $curriculum): array
    {
        $curriculum->loadMissing(['level', 'subject']);

        return [
            'id' => $curriculum->id,
            'level' => AcademicPresenter::level($curriculum->level),
            'subject' => AcademicPresenter::subject($curriculum->subject),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(CurriculumVersion $version, User $viewer): array
    {
        $version->loadMissing(['translations', 'author']);
        $titles = $version->translations->pluck('textbook_title', 'locale');

        return [
            'id' => $version->id,
            'version_number' => $version->version_number,
            'status' => $version->status->value,
            'textbook_edition' => $version->textbook_edition,
            'textbook_title' => ['bn' => $titles['bn'] ?? null, 'en' => $titles['en'] ?? null],
            'section_term' => $version->section_term->value,
            'author' => self::staffRef($version->author),
            'is_own' => $version->author_user_id === $viewer->id,
            'submitted_at' => $version->submitted_at?->toIso8601String(),
            'published_at' => $version->published_at?->toIso8601String(),
            'version' => $version->version,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function versionDetail(CurriculumVersion $version, User $viewer): array
    {
        $version->loadMissing(['curriculum', 'publishedBy']);
        $outline = CurriculumOutline::load($version);
        $problems = $version->status === CurriculumVersionStatus::Draft
            ? CurriculumProblems::of($outline, $version->page_count)
            : ['problems' => [], 'problem_count' => 0];

        return [
            ...self::summary($version, $viewer),
            'curriculum' => self::ref($version->curriculum),
            'page_count' => $version->page_count,
            'source_version_id' => $version->source_version_id,
            'published_by' => $version->publishedBy === null ? null : self::staffRef($version->publishedBy),
            'document_sha256' => $version->document_sha256,
            'chapters' => array_map(fn (array $chapter): array => [
                'id' => $chapter['id'],
                'lineage_id' => $chapter['lineage_id'],
                'number' => $chapter['number'],
                'page_start' => $chapter['page_start'],
                'page_end' => $chapter['page_end'],
                'title' => $chapter['title'],
                'topics' => array_map(fn (array $topic): array => [
                    'id' => $topic['id'],
                    'lineage_id' => $topic['lineage_id'],
                    'position' => $topic['position'],
                    'page_start' => $topic['page_start'],
                    'page_end' => $topic['page_end'],
                    'title' => $topic['title'],
                    'exercises' => $topic['exercises'],
                    'concepts' => $topic['concepts'],
                ], $chapter['topics']),
            ], $outline['chapters']),
            'concepts' => array_map(fn (array $concept): array => [
                'learning_concept_id' => $concept['learning_concept_id'],
                'key' => $concept['key'],
                'role' => $concept['role'],
                'level_number' => $concept['level_number'],
                'position' => $concept['position'],
                'name' => $concept['name'],
                'description' => $concept['description'],
            ], $outline['concepts']),
            'prerequisites' => $outline['prerequisites'],
            'misconceptions' => array_map(fn (array $misconception): array => [
                'learning_misconception_id' => $misconception['learning_misconception_id'],
                'key' => $misconception['key'],
                'concept' => $misconception['concept'],
                'position' => $misconception['position'],
                'title' => $misconception['title'],
                'learner_title' => $misconception['learner_title'],
                'teacher_tip' => $misconception['teacher_tip'],
                'guardian_tip' => $misconception['guardian_tip'],
            ], $outline['misconceptions']),
            'problems' => $problems['problems'],
            'problem_count' => $problems['problem_count'],
            'placement_impact' => self::placementImpact($version),
            'allowed_actions' => self::allowedActions($version, $viewer),
            'history' => self::history($version),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(CurriculumVersionEvent $event): array
    {
        $event->loadMissing('actor');

        return [
            'id' => $event->id,
            'event' => $event->event->value,
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'actor' => self::staffRef($event->actor),
            'message' => $event->message,
            'occurred_at' => $event->occurred_at->toIso8601String(),
        ];
    }

    /**
     * @return array{id: string, key: string, created_at: string|null}
     */
    public static function concept(LearningConcept $concept): array
    {
        return ['id' => $concept->id, 'key' => $concept->key, 'created_at' => $concept->created_at?->toIso8601String()];
    }

    /**
     * @return array{id: string, display_name: string|null}
     */
    public static function staffRef(?User $user): array
    {
        return ['id' => (string) $user?->id, 'display_name' => $user?->display_name];
    }

    /**
     * @return array{save: bool, submit: bool, request_changes: bool, publish: bool, discard: bool}
     */
    private static function allowedActions(CurriculumVersion $version, User $viewer): array
    {
        $own = $version->author_user_id === $viewer->id;
        $author = self::can($viewer, PermissionKey::PlatformCurriculumAuthor);
        $reviewer = self::can($viewer, PermissionKey::PlatformCurriculumReview);
        $draft = $version->status === CurriculumVersionStatus::Draft;
        $inReview = $version->status === CurriculumVersionStatus::InReview;

        return [
            'save' => $draft && $own && $author,
            'submit' => $draft && $own && $author,
            'request_changes' => $inReview && ! $own && $reviewer,
            'publish' => $inReview && ! $own && $reviewer,
            'discard' => ($draft && $own && $author) || (($draft || $inReview) && $reviewer),
        ];
    }

    /**
     * How many placed lessons this open version would drop if published;
     * null unless the version is open and a current version exists.
     *
     * @return array{lessons_losing_placement: int}|null
     */
    private static function placementImpact(CurriculumVersion $version): ?array
    {
        if (! $version->status->isOpen()) {
            return null;
        }

        $current = CurriculumVersion::query()->where('curriculum_id', $version->curriculum_id)->where('status', CurriculumVersionStatus::Published)->first();

        if ($current === null) {
            return null;
        }

        $count = 0;

        foreach (app()->tagged(ReportsCurriculumUsage::TAG) as $reporter) {
            $count += $reporter->lessonsLosingPlacement($current, $version);
        }

        return ['lessons_losing_placement' => $count];
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int}
     */
    private static function history(CurriculumVersion $version): array
    {
        $entries = CurriculumVersionEvent::query()
            ->where('curriculum_version_id', $version->id)
            ->with('actor')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_ENTRIES)
            ->get();

        return [
            'entries' => $entries->map(fn (CurriculumVersionEvent $event): array => self::event($event))->values()->all(),
            'total' => CurriculumVersionEvent::query()->where('curriculum_version_id', $version->id)->count(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function maybeSummary(?CurriculumVersion $version, User $viewer): ?array
    {
        return $version === null ? null : self::summary($version, $viewer);
    }

    private static function can(User $viewer, PermissionKey $permission): bool
    {
        return Gate::forUser($viewer)->allows($permission->value);
    }
}
