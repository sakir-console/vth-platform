<?php

namespace App\Modules\Curriculum\Actions;

use App\Modules\Curriculum\Enums\CurriculumVersionStatus;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Support\CurriculumDocument;
use App\Modules\Curriculum\Support\CurriculumJournal;
use App\Modules\Curriculum\Support\CurriculumLocks;
use App\Modules\Curriculum\Support\CurriculumOutline;
use App\Modules\Curriculum\Support\PrerequisiteGraph;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Saves the whole outline of a draft as one document (spec §5.4, D-131). The
 * document is applied as a diff keyed by stable row ids: kept rows are
 * updated in place (topics and exercises may move), new rows are inserted
 * with a server-issued lineage, missing rows are deleted. Everything runs
 * under the version row locked FOR UPDATE, in the exact order of §5.4, so
 * children are written only under their version's lock.
 *
 * Phase 5 (spec §5.1, §6.4, D-201): the draft's misconception catalogue
 * (C2, C3) references its concepts, so it is read and deleted (texts
 * first) before any concept, link or edge write, and re-inserted after
 * them: the registry keys by INSERT IGNORE and a locking re-select (the
 * learning_concepts path), then the catalogue rows and their texts. When
 * the document has no `misconceptions` key, the previous rows whose
 * concept the version still declares are re-inserted.
 */
final class SaveCurriculumDocument
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly CurriculumLocks $locks,
        private readonly CurriculumJournal $journal,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion, CurriculumDocument $document): CurriculumVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): CurriculumVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $document): CurriculumVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformCurriculumAuthor);
            $version = $this->locks->version($versionId);
            CurriculumLocks::assertAuthor($version, $actor);
            CurriculumLocks::assertStatus($version, CurriculumVersionStatus::Draft);
            CurriculumLocks::assertVersion($version, $expectedVersion);

            $existing = $this->existingRows($version);
            $this->assertIdsBelong($document, $existing);

            $cycle = PrerequisiteGraph::cycle($document->edges());

            if ($cycle !== null) {
                throw new RefusedRequest(ApiErrorCode::CurriculumVersionPrerequisiteCycle, 422, ['cycle' => $cycle]);
            }

            // 1b. The catalogue references the version's concepts (§5.1).
            $previousMisconceptions = $this->detachMisconceptions($version);

            $now = now();
            $conceptIds = $this->registry($actor, $version, $document, $now);

            // 2. Links and edges are rewritten in step 10.
            DB::table('curriculum_topic_concepts')->where('curriculum_version_id', $version->id)->delete();
            DB::table('curriculum_concept_prerequisites')->where('curriculum_version_id', $version->id)->delete();

            $ids = $this->upsertOutline($version, $document, $existing, $now);
            $this->deleteMissing($version, $ids);
            $this->saveConcepts($version, $document, $conceptIds, $now);
            $this->insertLinks($version, $document, $ids['topic_by_path'], $conceptIds, $now);
            $this->attachMisconceptions($actor, $version, $document, $conceptIds, $previousMisconceptions, $now);

            // 11. Version fields and texts.
            $this->texts('curriculum_version_translations', 'curriculum_version_id', [$version->id => $document->textbookTitle], 'textbook_title', $now);
            $version->forceFill([
                'textbook_edition' => $document->textbookEdition,
                'section_term' => $document->sectionTerm,
                'page_count' => $document->pageCount,
                'version' => $version->version + 1,
            ])->save();

            $this->journal->written('saved', $actor, $version);

            return $version;
        }));
    }

    /**
     * The version's existing chapters, topics and exercises, by id, with
     * their lineage.
     *
     * @return array{chapters: array<string, string>, topics: array<string, string>, exercises: array<string, string>}
     */
    private function existingRows(CurriculumVersion $version): array
    {
        return [
            'chapters' => DB::table('curriculum_chapters')->where('curriculum_version_id', $version->id)->pluck('lineage_id', 'id')->all(),
            'topics' => DB::table('curriculum_topics')->where('curriculum_version_id', $version->id)->pluck('lineage_id', 'id')->all(),
            'exercises' => DB::table('curriculum_exercises')->where('curriculum_version_id', $version->id)->pluck('lineage_id', 'id')->all(),
        ];
    }

    /**
     * Every id the client sent must be a row of this version.
     *
     * @param  array{chapters: array<string, string>, topics: array<string, string>, exercises: array<string, string>}  $existing
     */
    private function assertIdsBelong(CurriculumDocument $document, array $existing): void
    {
        $errors = [];

        foreach ($document->sentIds() as $kind => $ids) {
            foreach ($ids as $id => $path) {
                if (! isset($existing[$kind][$id])) {
                    $errors[$path] = [CurriculumDocument::message('exists', 'id')];
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * 1. Resolves every concept key to its registry row, creating missing
     * keys. Keys are inserted in key order with INSERT IGNORE, so a key
     * committed meanwhile by another transaction is reused (the keys are
     * then re-read with a locking read, which sees it); only the rows this
     * transaction created are audited.
     *
     * @return array<string, string> learning_concept_id by key
     */
    private function registry(User $actor, CurriculumVersion $version, CurriculumDocument $document, Carbon $now): array
    {
        $keys = $document->conceptKeys();
        sort($keys, SORT_STRING);

        if ($keys === []) {
            return [];
        }

        $found = DB::table('learning_concepts')->where('subject_id', $version->subject_id)->whereIn('key', $keys)->pluck('id', 'key')->all();
        $generated = [];

        foreach ($keys as $key) {
            if (! isset($found[$key])) {
                $generated[$key] = strtolower((string) Str::ulid());
            }
        }

        foreach ($generated as $key => $id) {
            DB::table('learning_concepts')->insertOrIgnore([
                'id' => $id, 'subject_id' => $version->subject_id, 'key' => $key, 'created_by_user_id' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        if ($generated === []) {
            return $found;
        }

        // A locking read: a key another transaction committed after this
        // transaction's snapshot was taken is invisible to a plain read.
        $resolved = DB::table('learning_concepts')->where('subject_id', $version->subject_id)->whereIn('key', $keys)->sharedLock()->pluck('id', 'key')->all();

        foreach ($generated as $key => $id) {
            if (($resolved[$key] ?? null) === $id) {
                $this->journal->conceptCreated($actor, $id, $version->subject_id, $version->id);
            }
        }

        return $resolved;
    }

    /**
     * 3–5. Chapters, topics and exercises, kept rows updated in place, new
     * rows inserted; their translations upserted per locale.
     *
     * @param  array{chapters: array<string, string>, topics: array<string, string>, exercises: array<string, string>}  $existing
     * @return array{chapters: list<string>, topics: list<string>, exercises: list<string>, topic_by_path: array<string, string>}
     */
    private function upsertOutline(CurriculumVersion $version, CurriculumDocument $document, array $existing, Carbon $now): array
    {
        $chapters = [];
        $chapterTitles = [];
        $topics = [];
        $topicTitles = [];
        $exercises = [];
        $topicByPath = [];

        foreach ($document->chapters as $chapter) {
            $chapterId = $chapter['id'] ?? self::ulid();
            $chapters[] = [
                'id' => $chapterId, 'curriculum_version_id' => $version->id, 'lineage_id' => $existing['chapters'][$chapterId] ?? self::ulid(),
                'number' => $chapter['number'], 'page_start' => $chapter['page_start'], 'page_end' => $chapter['page_end'], 'created_at' => $now, 'updated_at' => $now,
            ];
            $chapterTitles[$chapterId] = $chapter['title'];

            foreach ($chapter['topics'] as $topic) {
                $topicId = $topic['id'] ?? self::ulid();
                $topicByPath[$topic['path']] = $topicId;
                $topics[] = [
                    'id' => $topicId, 'curriculum_version_id' => $version->id, 'curriculum_chapter_id' => $chapterId,
                    'lineage_id' => $existing['topics'][$topicId] ?? self::ulid(), 'position' => $topic['position'],
                    'page_start' => $topic['page_start'], 'page_end' => $topic['page_end'], 'created_at' => $now, 'updated_at' => $now,
                ];
                $topicTitles[$topicId] = $topic['title'];

                foreach ($topic['exercises'] as $exercise) {
                    $exerciseId = $exercise['id'] ?? self::ulid();
                    $exercises[] = [
                        'id' => $exerciseId, 'curriculum_version_id' => $version->id, 'curriculum_topic_id' => $topicId,
                        'lineage_id' => $existing['exercises'][$exerciseId] ?? self::ulid(), 'page_number' => $exercise['page_number'],
                        'label' => $exercise['label'], 'position' => $exercise['position'], 'created_at' => $now, 'updated_at' => $now,
                    ];
                }
            }
        }

        self::upsert('curriculum_chapters', $chapters, ['number', 'page_start', 'page_end', 'updated_at']);
        $this->texts('curriculum_chapter_translations', 'curriculum_chapter_id', $chapterTitles, 'title', $now);
        self::upsert('curriculum_topics', $topics, ['curriculum_chapter_id', 'position', 'page_start', 'page_end', 'updated_at']);
        $this->texts('curriculum_topic_translations', 'curriculum_topic_id', $topicTitles, 'title', $now);
        self::upsert('curriculum_exercises', $exercises, ['curriculum_topic_id', 'page_number', 'label', 'position', 'updated_at']);

        return [
            'chapters' => array_column($chapters, 'id'),
            'topics' => array_column($topics, 'id'),
            'exercises' => array_column($exercises, 'id'),
            'topic_by_path' => $topicByPath,
        ];
    }

    /**
     * 6–8. Exercises, then topics, then chapters absent from the document,
     * each with its translations first.
     *
     * @param  array{chapters: list<string>, topics: list<string>, exercises: list<string>}  $kept
     */
    private function deleteMissing(CurriculumVersion $version, array $kept): void
    {
        DB::table('curriculum_exercises')->where('curriculum_version_id', $version->id)->whereNotIn('id', $kept['exercises'] ?: [''])->delete();

        $topics = DB::table('curriculum_topics')->where('curriculum_version_id', $version->id)->whereNotIn('id', $kept['topics'] ?: [''])->pluck('id')->all();

        if ($topics !== []) {
            DB::table('curriculum_topic_translations')->whereIn('curriculum_topic_id', $topics)->delete();
            DB::table('curriculum_topics')->whereIn('id', $topics)->delete();
        }

        $chapters = DB::table('curriculum_chapters')->where('curriculum_version_id', $version->id)->whereNotIn('id', $kept['chapters'] ?: [''])->pluck('id')->all();

        if ($chapters !== []) {
            DB::table('curriculum_chapter_translations')->whereIn('curriculum_chapter_id', $chapters)->delete();
            DB::table('curriculum_chapters')->whereIn('id', $chapters)->delete();
        }
    }

    /**
     * 9. Version concepts absent from the document are deleted with their
     * translations; the rest are upserted with their names.
     *
     * @param  array<string, string>  $conceptIds
     */
    private function saveConcepts(CurriculumVersion $version, CurriculumDocument $document, array $conceptIds, Carbon $now): void
    {
        $existing = DB::table('curriculum_version_concepts')->where('curriculum_version_id', $version->id)->pluck('id', 'learning_concept_id')->all();
        $wanted = [];

        foreach ($document->concepts as $concept) {
            $wanted[$conceptIds[$concept['key']]] = $concept;
        }

        $removed = array_values(array_diff_key($existing, $wanted));

        if ($removed !== []) {
            DB::table('curriculum_version_concept_translations')->whereIn('curriculum_version_concept_id', $removed)->delete();
            DB::table('curriculum_version_concepts')->whereIn('id', $removed)->delete();
        }

        $rows = [];
        $texts = [];

        foreach ($wanted as $learningConceptId => $concept) {
            $id = $existing[$learningConceptId] ?? self::ulid();
            $rows[] = [
                'id' => $id, 'curriculum_version_id' => $version->id, 'subject_id' => $version->subject_id, 'learning_concept_id' => $learningConceptId,
                'role' => $concept['role'], 'level_number' => $concept['role'] === 'foundation' ? $concept['level_number'] : null,
                'position' => $concept['position'], 'created_at' => $now, 'updated_at' => $now,
            ];
            $texts[$id] = ['name' => $concept['name'], 'description' => $concept['description']];
        }

        self::upsert('curriculum_version_concepts', $rows, ['role', 'level_number', 'position', 'updated_at']);

        $upserts = [];

        foreach ($texts as $id => $text) {
            foreach (['bn', 'en'] as $locale) {
                if ($text['name'][$locale] === null) {
                    DB::table('curriculum_version_concept_translations')->where('curriculum_version_concept_id', $id)->where('locale', $locale)->delete();

                    continue;
                }

                $upserts[] = [
                    'curriculum_version_concept_id' => $id, 'locale' => $locale, 'name' => $text['name'][$locale],
                    'description' => $text['description'][$locale], 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($upserts, 500) as $chunk) {
            DB::table('curriculum_version_concept_translations')->upsert($chunk, ['curriculum_version_concept_id', 'locale'], ['name', 'description', 'updated_at']);
        }
    }

    /**
     * 10. Topic links and prerequisite edges from the document.
     *
     * @param  array<string, string>  $topicByPath
     * @param  array<string, string>  $conceptIds
     */
    private function insertLinks(CurriculumVersion $version, CurriculumDocument $document, array $topicByPath, array $conceptIds, Carbon $now): void
    {
        $links = [];

        foreach ($document->chapters as $chapter) {
            foreach ($chapter['topics'] as $topic) {
                foreach ($topic['concepts'] as $link) {
                    $links[] = [
                        'curriculum_version_id' => $version->id, 'curriculum_topic_id' => $topicByPath[$topic['path']],
                        'learning_concept_id' => $conceptIds[$link['key']], 'relation' => $link['relation'], 'created_at' => $now,
                    ];
                }
            }
        }

        foreach (array_chunk($links, 500) as $chunk) {
            DB::table('curriculum_topic_concepts')->insert($chunk);
        }

        $edges = array_map(fn (array $edge): array => [
            'curriculum_version_id' => $version->id, 'learning_concept_id' => $conceptIds[$edge['concept']],
            'prerequisite_concept_id' => $conceptIds[$edge['requires']], 'created_at' => $now,
        ], $document->prerequisites);

        foreach (array_chunk($edges, 500) as $chunk) {
            DB::table('curriculum_concept_prerequisites')->insert($chunk);
        }
    }

    /**
     * 1b. Reads the draft's catalogue with its texts, then deletes the
     * texts and the rows (they are never referenced: links, targets and
     * runs reference published versions only).
     *
     * @return list<array{learning_misconception_id: string, learning_concept_id: string, texts: array<string, array<string, string|null>>}>
     */
    private function detachMisconceptions(CurriculumVersion $version): array
    {
        $rows = DB::table('curriculum_version_misconceptions')->where('curriculum_version_id', $version->id)->orderBy('position')->orderBy('id')->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $ids = $rows->pluck('id')->all();
        $texts = [];

        foreach (DB::table('curriculum_misconception_translations')->whereIn('curriculum_version_misconception_id', $ids)->get() as $text) {
            foreach (CurriculumOutline::MISCONCEPTION_TEXTS as $field) {
                $texts[$text->curriculum_version_misconception_id][$field][$text->locale] = $text->{$field};
            }
        }

        DB::table('curriculum_misconception_translations')->whereIn('curriculum_version_misconception_id', $ids)->delete();
        DB::table('curriculum_version_misconceptions')->whereIn('id', $ids)->delete();

        return $rows->map(function (object $row) use ($texts): array {
            $entry = ['learning_misconception_id' => (string) $row->learning_misconception_id, 'learning_concept_id' => (string) $row->learning_concept_id, 'texts' => []];

            foreach (CurriculumOutline::MISCONCEPTION_TEXTS as $field) {
                $entry['texts'][$field] = ['bn' => $texts[$row->id][$field]['bn'] ?? null, 'en' => $texts[$row->id][$field]['en'] ?? null];
            }

            return $entry;
        })->values()->all();
    }

    /**
     * 12. The catalogue of the document (list order is the position), or,
     * when the key is absent, the previous rows whose concept the version
     * still declares. New keys enter the per-subject registry with INSERT
     * IGNORE, then every key is re-read with a locking read.
     *
     * @param  array<string, string>  $conceptIds  learning_concept_id by concept key
     * @param  list<array{learning_misconception_id: string, learning_concept_id: string, texts: array<string, array<string, string|null>>}>  $previous
     */
    private function attachMisconceptions(User $actor, CurriculumVersion $version, CurriculumDocument $document, array $conceptIds, array $previous, Carbon $now): void
    {
        $entries = [];

        if ($document->misconceptions === null) {
            $declared = array_flip(array_values($conceptIds));

            foreach ($previous as $row) {
                if (isset($declared[$row['learning_concept_id']])) {
                    $entries[] = $row;
                }
            }
        } elseif ($document->misconceptions !== []) {
            $registry = $this->misconceptionRegistry($actor, $version, array_column($document->misconceptions, 'key'), $now);

            foreach ($document->misconceptions as $misconception) {
                $texts = [];

                foreach (CurriculumOutline::MISCONCEPTION_TEXTS as $field) {
                    $texts[$field] = $misconception[$field];
                }

                $entries[] = [
                    'learning_misconception_id' => $registry[$misconception['key']],
                    'learning_concept_id' => $conceptIds[$misconception['concept']],
                    'texts' => $texts,
                ];
            }
        }

        $rows = [];
        $translations = [];

        foreach ($entries as $index => $entry) {
            $id = self::ulid();
            $rows[] = [
                'id' => $id, 'curriculum_version_id' => $version->id, 'subject_id' => $version->subject_id,
                'learning_misconception_id' => $entry['learning_misconception_id'], 'learning_concept_id' => $entry['learning_concept_id'],
                'position' => $index + 1, 'created_at' => $now, 'updated_at' => $now,
            ];

            foreach (['bn', 'en'] as $locale) {
                $values = [];

                foreach (CurriculumOutline::MISCONCEPTION_TEXTS as $field) {
                    $values[$field] = $entry['texts'][$field][$locale] ?? null;
                }

                if (array_filter($values, fn (?string $text): bool => $text !== null) !== []) {
                    $translations[] = ['curriculum_version_misconception_id' => $id, 'locale' => $locale, ...$values, 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('curriculum_version_misconceptions')->insert($chunk);
        }

        foreach (array_chunk($translations, 500) as $chunk) {
            DB::table('curriculum_misconception_translations')->insert($chunk);
        }
    }

    /**
     * Resolves misconception keys to their per-subject registry rows,
     * creating missing keys in key order with INSERT IGNORE; a key another
     * transaction committed meanwhile is found by the locking re-select,
     * which fails loudly if a key is still missing.
     *
     * @param  list<string>  $keys
     * @return array<string, string> learning_misconception_id by key
     */
    private function misconceptionRegistry(User $actor, CurriculumVersion $version, array $keys, Carbon $now): array
    {
        sort($keys, SORT_STRING);
        $found = DB::table('learning_misconceptions')->where('subject_id', $version->subject_id)->whereIn('key', $keys)->pluck('id', 'key')->all();
        $missing = array_values(array_diff($keys, array_keys($found)));

        if ($missing === []) {
            return $found;
        }

        foreach ($missing as $key) {
            DB::table('learning_misconceptions')->insertOrIgnore([
                'id' => self::ulid(), 'subject_id' => $version->subject_id, 'key' => $key, 'created_by_user_id' => $actor->id, 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // A locking read: a key committed after this transaction's snapshot
        // is invisible to a plain read.
        $resolved = DB::table('learning_misconceptions')->where('subject_id', $version->subject_id)->whereIn('key', $keys)->sharedLock()->pluck('id', 'key')->all();

        foreach ($keys as $key) {
            if (! isset($resolved[$key])) {
                throw new RuntimeException("The misconception key {$key} could not be resolved.");
            }
        }

        return $resolved;
    }

    /**
     * Upserts a text per locale; a null text deletes that locale's row.
     *
     * @param  array<string, array{bn: string|null, en: string|null}>  $texts  by owner id
     */
    private function texts(string $table, string $ownerColumn, array $texts, string $column, Carbon $now): void
    {
        $upserts = [];
        $deletes = ['bn' => [], 'en' => []];

        foreach ($texts as $ownerId => $text) {
            foreach (['bn', 'en'] as $locale) {
                if ($text[$locale] === null) {
                    $deletes[$locale][] = $ownerId;
                } else {
                    $upserts[] = [$ownerColumn => $ownerId, 'locale' => $locale, $column => $text[$locale], 'created_at' => $now, 'updated_at' => $now];
                }
            }
        }

        foreach ($deletes as $locale => $owners) {
            foreach (array_chunk($owners, 500) as $chunk) {
                DB::table($table)->whereIn($ownerColumn, $chunk)->where('locale', $locale)->delete();
            }
        }

        foreach (array_chunk($upserts, 500) as $chunk) {
            DB::table($table)->upsert($chunk, [$ownerColumn, 'locale'], [$column, 'updated_at']);
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $update
     */
    private static function upsert(string $table, array $rows, array $update): void
    {
        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table($table)->upsert($chunk, ['id'], $update);
        }
    }

    private static function ulid(): string
    {
        return strtolower((string) Str::ulid());
    }
}
