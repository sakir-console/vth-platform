<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentKind;
use App\Modules\Content\Enums\ContentVersionEventType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\ContentJournal;
use App\Modules\Content\Support\ContentLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use App\Support\Text\PlainText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a lesson or refresher with its first draft (spec §5.2). The
 * curricula row is locked shared; the curriculum must have a current
 * published version, which the draft is pinned to, and the topic, exercise
 * and concepts must belong to that version.
 */
final class CreateContent
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
    ) {}

    /**
     * @param  list<string>  $conceptIds
     * @param  array{bn: string, en: string|null}  $title
     */
    public function handle(User $actor, string $curriculumId, ContentKind $kind, ContentAnchor $anchor, ?string $topicId, ?string $exerciseId, array $conceptIds, array $title): ContentVersion
    {
        return $this->transaction->run(function () use ($actor, $curriculumId, $kind, $anchor, $topicId, $exerciseId, $conceptIds, $title): ContentVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformContentAuthor);
            $curriculum = $this->locks->curriculum($curriculumId);
            $current = AnchorMapper::current($curriculum->id, lock: true) ?? throw new RefusedRequest(ApiErrorCode::CurriculumVersionNoPublished, 422);

            $errors = [];
            $topic = null;

            if ($anchor === ContentAnchor::Topic && $topicId !== null) {
                $topic = AnchorMapper::topicOf($topicId, [$current->id]);

                if ($topic === null) {
                    $errors['curriculum_topic_id'][] = BlockSchema::message('exists', 'curriculum_topic_id');
                }
            }

            if ($exerciseId !== null && $topic !== null && AnchorMapper::exerciseOf($exerciseId, $topic->id) === null) {
                $errors['curriculum_exercise_id'][] = BlockSchema::message('exists', 'curriculum_exercise_id');
            }

            $known = AnchorMapper::conceptsOf([$current->id]);

            foreach ($conceptIds as $index => $id) {
                if (! isset($known[$id])) {
                    $errors['learning_concept_ids.'.$index][] = BlockSchema::message('exists', 'learning_concept_ids');
                }
            }

            if ($errors !== []) {
                throw ValidationException::withMessages($errors);
            }

            $content = new Content;
            $content->forceFill([
                'curriculum_id' => $curriculum->id,
                'kind' => $kind,
                'anchor' => $anchor,
                'created_by_user_id' => $actor->id,
            ])->save();

            $version = new ContentVersion;
            $version->forceFill([
                'content_id' => $content->id,
                'curriculum_id' => $curriculum->id,
                'anchor' => $anchor,
                'curriculum_version_id' => $current->id,
                'curriculum_topic_id' => $topic?->id,
                'curriculum_exercise_id' => $topic !== null ? $exerciseId : null,
                'version_number' => 1,
                'status' => ContentVersionStatus::Draft,
                'author_user_id' => $actor->id,
                'version' => 1,
            ])->save();

            $now = now();
            $rows = [];

            foreach (['bn', 'en'] as $locale) {
                $text = PlainText::cleanOrNull($title[$locale] ?? null);

                if ($text !== null) {
                    $rows[] = ['content_version_id' => $version->id, 'locale' => $locale, 'title' => $text, 'summary' => null, 'created_at' => $now, 'updated_at' => $now];
                }
            }

            DB::table('content_version_translations')->insert($rows);
            DB::table('content_version_concepts')->insert(array_map(fn (string $id): array => [
                'content_version_id' => $version->id, 'curriculum_version_id' => $current->id, 'learning_concept_id' => $id, 'created_at' => $now,
            ], $conceptIds));

            $this->journal->event($version, ContentVersionEventType::Created, $actor, null, ContentVersionStatus::Draft->value);
            $this->journal->contentCreated($actor, $content, $version->curriculum_topic_id);
            $this->journal->versionCreated($actor, $version);

            return $version;
        });
    }
}
