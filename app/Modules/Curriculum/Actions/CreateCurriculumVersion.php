<?php

namespace App\Modules\Curriculum\Actions;

use App\Modules\Curriculum\Enums\CurriculumVersionEventType;
use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Enums\SectionTerm;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumJournal;
use App\Modules\Curriculum\Support\CurriculumLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Starts a new draft of a curriculum (spec §5.1). The curricula row is
 * locked first, so two drafts can never start together; the open-version
 * unique key is the backstop. When a current published version exists the
 * draft copies it: chapters, topics and exercises get new ids and keep
 * their lineage; translations, version concepts, topic links and edges are
 * copied too.
 *
 * Phase 5 (spec §5.1, D-201): the misconception catalogue and its texts
 * are copied as well (the same registry ids, new row ids).
 */
final class CreateCurriculumVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CurriculumLocks $locks,
        private readonly CurriculumJournal $journal,
    ) {}

    /**
     * @param  array{bn: string, en: string|null}  $title
     */
    public function handle(User $actor, string $curriculumId, string $edition, array $title, ?SectionTerm $term): CurriculumVersion
    {
        try {
            return $this->transaction->run(function () use ($actor, $curriculumId, $edition, $title, $term): CurriculumVersion {
                $this->locks->recheck($actor, PermissionKey::PlatformCurriculumAuthor);
                $curriculum = $this->locks->curriculum($curriculumId);

                $open = CurriculumVersion::query()->where('curriculum_id', $curriculum->id)
                    ->whereIn('status', [CurriculumVersionStatus::Draft->value, CurriculumVersionStatus::InReview->value])
                    ->lockForUpdate()
                    ->value('id');

                if ($open !== null) {
                    throw new RefusedRequest(ApiErrorCode::CurriculumVersionOpenExists, 422, ['open_version_id' => $open]);
                }

                $current = CurriculumVersion::query()->where('curriculum_id', $curriculum->id)
                    ->where('status', CurriculumVersionStatus::Published)
                    ->lockForUpdate()
                    ->first();

                $version = new CurriculumVersion;
                $version->forceFill([
                    'curriculum_id' => $curriculum->id,
                    'subject_id' => $curriculum->subject_id,
                    'version_number' => ((int) CurriculumVersion::query()->where('curriculum_id', $curriculum->id)->max('version_number')) + 1,
                    'status' => CurriculumVersionStatus::Draft,
                    'textbook_edition' => PlainText::clean($edition),
                    'section_term' => $term ?? $current?->section_term ?? SectionTerm::Chapter,
                    'page_count' => $current?->page_count,
                    'author_user_id' => $actor->id,
                    'source_version_id' => $current?->id,
                    'version' => 1,
                ])->save();

                $now = now();
                $titles = [];

                foreach (['bn', 'en'] as $locale) {
                    $text = PlainText::cleanOrNull($title[$locale] ?? null);

                    if ($text !== null) {
                        $titles[] = ['curriculum_version_id' => $version->id, 'locale' => $locale, 'textbook_title' => $text, 'created_at' => $now, 'updated_at' => $now];
                    }
                }

                DB::table('curriculum_version_translations')->insert($titles);

                if ($current !== null) {
                    $this->copy($current, $version);
                }

                $this->journal->event($version, CurriculumVersionEventType::Created, $actor, null, CurriculumVersionStatus::Draft->value);
                $this->journal->written('created', $actor, $version);

                return $version;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'curriculum_versions_open_unique')) {
                $open = CurriculumVersion::query()->where('open_curriculum_id', $curriculumId)->value('id');

                throw new RefusedRequest(ApiErrorCode::CurriculumVersionOpenExists, 422, ['open_version_id' => $open]);
            }

            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }

    /**
     * Copies the outline of the current version into the new draft.
     */
    private function copy(CurriculumVersion $from, CurriculumVersion $to): void
    {
        $now = now();
        $chapterIds = [];
        $topicIds = [];

        $chapters = DB::table('curriculum_chapters')->where('curriculum_version_id', $from->id)->orderBy('number')->orderBy('id')->get();
        $rows = [];

        foreach ($chapters as $chapter) {
            $chapterIds[$chapter->id] = self::ulid();
            $rows[] = [
                'id' => $chapterIds[$chapter->id], 'curriculum_version_id' => $to->id, 'lineage_id' => $chapter->lineage_id, 'number' => $chapter->number,
                'page_start' => $chapter->page_start, 'page_end' => $chapter->page_end, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        self::insert('curriculum_chapters', $rows);
        self::insert('curriculum_chapter_translations', DB::table('curriculum_chapter_translations')->whereIn('curriculum_chapter_id', array_keys($chapterIds))->get()
            ->map(fn (object $row): array => ['curriculum_chapter_id' => $chapterIds[$row->curriculum_chapter_id], 'locale' => $row->locale, 'title' => $row->title, 'created_at' => $now, 'updated_at' => $now])
            ->all());

        $rows = [];

        foreach (DB::table('curriculum_topics')->where('curriculum_version_id', $from->id)->orderBy('id')->get() as $topic) {
            $topicIds[$topic->id] = self::ulid();
            $rows[] = [
                'id' => $topicIds[$topic->id], 'curriculum_version_id' => $to->id, 'curriculum_chapter_id' => $chapterIds[$topic->curriculum_chapter_id],
                'lineage_id' => $topic->lineage_id, 'position' => $topic->position, 'page_start' => $topic->page_start, 'page_end' => $topic->page_end,
                'created_at' => $now, 'updated_at' => $now,
            ];
        }

        self::insert('curriculum_topics', $rows);
        self::insert('curriculum_topic_translations', DB::table('curriculum_topic_translations')->whereIn('curriculum_topic_id', array_keys($topicIds))->get()
            ->map(fn (object $row): array => ['curriculum_topic_id' => $topicIds[$row->curriculum_topic_id], 'locale' => $row->locale, 'title' => $row->title, 'created_at' => $now, 'updated_at' => $now])
            ->all());

        self::insert('curriculum_exercises', DB::table('curriculum_exercises')->where('curriculum_version_id', $from->id)->orderBy('id')->get()
            ->map(fn (object $row): array => [
                'id' => self::ulid(), 'curriculum_version_id' => $to->id, 'curriculum_topic_id' => $topicIds[$row->curriculum_topic_id], 'lineage_id' => $row->lineage_id,
                'page_number' => $row->page_number, 'label' => $row->label, 'position' => $row->position, 'created_at' => $now, 'updated_at' => $now,
            ])
            ->all());

        $conceptIds = [];
        $rows = [];

        foreach (DB::table('curriculum_version_concepts')->where('curriculum_version_id', $from->id)->orderBy('position')->get() as $concept) {
            $conceptIds[$concept->id] = self::ulid();
            $rows[] = [
                'id' => $conceptIds[$concept->id], 'curriculum_version_id' => $to->id, 'subject_id' => $to->subject_id, 'learning_concept_id' => $concept->learning_concept_id,
                'role' => $concept->role, 'level_number' => $concept->level_number, 'position' => $concept->position, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        self::insert('curriculum_version_concepts', $rows);
        self::insert('curriculum_version_concept_translations', DB::table('curriculum_version_concept_translations')->whereIn('curriculum_version_concept_id', array_keys($conceptIds))->get()
            ->map(fn (object $row): array => [
                'curriculum_version_concept_id' => $conceptIds[$row->curriculum_version_concept_id], 'locale' => $row->locale, 'name' => $row->name,
                'description' => $row->description, 'created_at' => $now, 'updated_at' => $now,
            ])
            ->all());

        self::insert('curriculum_topic_concepts', DB::table('curriculum_topic_concepts')->where('curriculum_version_id', $from->id)->get()
            ->map(fn (object $row): array => [
                'curriculum_version_id' => $to->id, 'curriculum_topic_id' => $topicIds[$row->curriculum_topic_id], 'learning_concept_id' => $row->learning_concept_id,
                'relation' => $row->relation, 'created_at' => $now,
            ])
            ->all());

        self::insert('curriculum_concept_prerequisites', DB::table('curriculum_concept_prerequisites')->where('curriculum_version_id', $from->id)->get()
            ->map(fn (object $row): array => [
                'curriculum_version_id' => $to->id, 'learning_concept_id' => $row->learning_concept_id, 'prerequisite_concept_id' => $row->prerequisite_concept_id, 'created_at' => $now,
            ])
            ->all());

        // Phase 5: the misconception catalogue (C2) and its texts (C3).
        $misconceptionIds = [];
        $rows = [];

        foreach (DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $from->id)->orderBy('position')->get() as $misconception) {
            $misconceptionIds[$misconception->id] = self::ulid();
            $rows[] = [
                'id' => $misconceptionIds[$misconception->id], 'curriculum_version_id' => $to->id, 'subject_id' => $to->subject_id,
                'learning_misconception_id' => $misconception->learning_misconception_id, 'learning_concept_id' => $misconception->learning_concept_id,
                'position' => $misconception->position, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        self::insert('curriculum_version_misconceptions', $rows);
        self::insert('curriculum_misconception_translations', $misconceptionIds === [] ? [] : DB::table('curriculum_misconception_translations')->whereIn('curriculum_version_misconception_id', array_keys($misconceptionIds))->get()
            ->map(fn (object $row): array => [
                'curriculum_version_misconception_id' => $misconceptionIds[$row->curriculum_version_misconception_id], 'locale' => $row->locale, 'title' => $row->title,
                'learner_title' => $row->learner_title, 'teacher_tip' => $row->teacher_tip, 'guardian_tip' => $row->guardian_tip, 'created_at' => $now, 'updated_at' => $now,
            ])
            ->all());
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private static function insert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    private static function ulid(): string
    {
        return strtolower((string) Str::ulid());
    }
}
