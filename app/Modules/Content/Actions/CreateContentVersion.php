<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Checks\CheckQuestionWriter;
use App\Modules\Content\Checks\MisconceptionLinks;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Slides\SlideWriter;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\ContentJournal;
use App\Modules\Content\Support\ContentLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Starts a new draft of a lesson (spec §5.2 "— → draft vN"). The curricula
 * row is locked shared and the contents row for update, so two drafts can
 * never start together (the open-version unique key is the backstop). The
 * lesson's versions are read with locking reads once the contents row is
 * held, so a version committed while this request waited is seen (the
 * snapshot taken by the authority re-check predates it). The
 * source is the latest version that is not discarded (the latest one if all
 * are). The draft is re-pinned to the current curriculum version (§5.9):
 * a topic by lineage (or the topic the author chose), its exercise by
 * lineage, and the concepts the current version still has. Blocks get new
 * ids and keep their lineage; texts and metadata are copied. Check
 * questions (with options and items) and pre-made slides are copied the
 * same way (spec §5.4); a question keeps its concept link only when the
 * new draft keeps that concept.
 *
 * Phase 5 (spec §5.2): the misconception links follow their questions and
 * options by lineage, and a practice set's target is copied, each only
 * when the new draft's pin declares the misconception (MisconceptionLinks).
 */
final class CreateContentVersion
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
        private readonly CheckQuestionWriter $checks,
        private readonly SlideWriter $slides,
        private readonly MisconceptionLinks $links,
    ) {}

    public function handle(User $actor, string $contentId, ?string $topicId): ContentVersion
    {
        try {
            return $this->transaction->run(function () use ($actor, $contentId, $topicId): ContentVersion {
                $this->locks->recheck($actor, PermissionKey::PlatformContentAuthor);
                $this->locks->curriculum(ContentLocks::curriculumIdOfContent($contentId));
                $content = $this->locks->content($contentId);

                $open = ContentVersion::query()->where('content_id', $content->id)
                    ->whereIn('status', [ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value])
                    ->lockForUpdate()
                    ->value('id');

                if ($open !== null) {
                    throw new RefusedRequest(ApiErrorCode::ContentVersionOpenExists, 422, ['open_version_id' => $open]);
                }

                $current = AnchorMapper::current($content->curriculum_id, lock: true) ?? throw new RefusedRequest(ApiErrorCode::CurriculumVersionNoPublished, 422);
                $source = ContentVersion::query()->where('content_id', $content->id)
                    ->orderByRaw('status = ? asc', [ContentVersionStatus::Discarded->value])
                    ->orderByDesc('version_number')
                    ->lockForUpdate()
                    ->firstOrFail();

                [$topic, $exercise] = $this->anchor($content->anchor, $source, $current->id, $topicId);
                $concepts = AnchorMapper::keepConcepts(
                    DB::table('content_version_concepts')->where('content_version_id', $source->id)->orderBy('learning_concept_id')->pluck('learning_concept_id')->map(fn (mixed $id): string => (string) $id)->all(),
                    $current->id,
                );

                $version = new ContentVersion;
                $version->forceFill([
                    'content_id' => $content->id,
                    'curriculum_id' => $content->curriculum_id,
                    'anchor' => $content->anchor,
                    'curriculum_version_id' => $current->id,
                    'curriculum_topic_id' => $topic,
                    'curriculum_exercise_id' => $exercise,
                    'version_number' => ((int) ContentVersion::query()->where('content_id', $content->id)->lockForUpdate()->max('version_number')) + 1,
                    'status' => ContentVersionStatus::Draft,
                    'page_start' => $source->page_start,
                    'page_end' => $source->page_end,
                    'estimated_minutes' => $source->estimated_minutes,
                    'author_user_id' => $actor->id,
                    'source_version_id' => $source->id,
                    'version' => 1,
                ])->save();

                $this->copy($source, $version, $concepts, $current->id);

                $this->journal->event($version, ContentVersionEventType::Created, $actor, null, ContentVersionStatus::Draft->value);
                $this->journal->versionCreated($actor, $version);

                return $version;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if (str_contains($exception->getMessage(), 'content_versions_open_unique')) {
                $open = ContentVersion::query()->where('open_content_id', $contentId)->value('id');

                throw new RefusedRequest(ApiErrorCode::ContentVersionOpenExists, 422, ['open_version_id' => $open]);
            }

            throw new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }

    /**
     * The topic and exercise of the new draft in the current version.
     *
     * @return array{0: string|null, 1: string|null}
     */
    private function anchor(ContentAnchor $anchor, ContentVersion $source, string $currentId, ?string $topicId): array
    {
        if ($anchor === ContentAnchor::Concept) {
            if ($topicId !== null) {
                throw ValidationException::withMessages(['curriculum_topic_id' => [BlockSchema::message('prohibited', 'curriculum_topic_id')]]);
            }

            return [null, null];
        }

        if ($topicId !== null) {
            $chosen = AnchorMapper::topicOf($topicId, [$currentId])
                ?? throw ValidationException::withMessages(['curriculum_topic_id' => [BlockSchema::message('exists', 'curriculum_topic_id')]]);

            return [$chosen->id, AnchorMapper::mapExercise($source->curriculum_exercise_id, $chosen->id)];
        }

        $topic = $source->curriculum_topic_id === null ? null : AnchorMapper::mapTopic($source->curriculum_topic_id, $currentId);

        if ($topic === null) {
            throw new RefusedRequest(ApiErrorCode::ContentVersionAnchorUnavailable, 422, ['field' => 'curriculum_topic_id']);
        }

        return [$topic, AnchorMapper::mapExercise($source->curriculum_exercise_id, $topic)];
    }

    /**
     * Copies texts, concepts, blocks (new ids, same lineage) and block
     * translations of the source into the new draft.
     *
     * @param  list<string>  $concepts
     */
    private function copy(ContentVersion $from, ContentVersion $to, array $concepts, string $currentId): void
    {
        $now = now();

        DB::table('content_version_translations')->insert(DB::table('content_version_translations')->where('content_version_id', $from->id)->get()
            ->map(fn (object $row): array => ['content_version_id' => $to->id, 'locale' => $row->locale, 'title' => $row->title, 'summary' => $row->summary, 'created_at' => $now, 'updated_at' => $now])
            ->all());

        DB::table('content_version_concepts')->insert(array_map(fn (string $id): array => [
            'content_version_id' => $to->id, 'curriculum_version_id' => $currentId, 'learning_concept_id' => $id, 'created_at' => $now,
        ], $concepts));

        $blockIds = [];
        $blocks = [];

        foreach (DB::table('content_blocks')->where('content_version_id', $from->id)->orderBy('variant')->orderBy('position')->orderBy('id')->get() as $block) {
            $blockIds[$block->id] = strtolower((string) Str::ulid());
            $blocks[] = [
                'id' => $blockIds[$block->id], 'content_version_id' => $to->id, 'lineage_id' => $block->lineage_id, 'variant' => $block->variant,
                'position' => $block->position, 'type' => $block->type, 'settings' => $block->settings, 'image_media_id' => $block->image_media_id,
                'image_media_kind' => $block->image_media_kind, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($blocks, 200) as $chunk) {
            DB::table('content_blocks')->insert($chunk);
        }

        $translations = DB::table('content_block_translations')->whereIn('content_block_id', array_keys($blockIds))->get()
            ->map(fn (object $row): array => [
                'content_block_id' => $blockIds[$row->content_block_id], 'block_type' => $row->block_type, 'locale' => $row->locale, 'body' => $row->body,
                'audio_media_id' => $row->audio_media_id, 'audio_media_kind' => $row->audio_media_kind, 'created_at' => $now, 'updated_at' => $now,
            ])
            ->all();

        foreach (array_chunk($translations, 200) as $chunk) {
            DB::table('content_block_translations')->insert($chunk);
        }

        $this->checks->copy($from, $to, $concepts, $now);
        $this->links->copy($from, $to, $now);
        $this->slides->copy($from, $to, $now);
    }
}
