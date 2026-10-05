<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Checks\CheckQuestionWriter;
use App\Modules\Content\Checks\MisconceptionLinks;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Enums\MediaKind;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Media\StoredLottieCheck;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Slides\SlideWriter;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\ContentDocument;
use App\Modules\Content\Support\ContentJournal;
use App\Modules\Content\Support\ContentLocks;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Saves a whole lesson draft as one document (spec §5.5, D-131). The
 * curricula row is locked shared, then the version FOR UPDATE, then the
 * referenced media shared. After the checks that need the database (block
 * ids of this version, no type change, topic, exercise and concepts of the
 * pinned or the current curriculum version, stored media of the right
 * kind), the draft is re-pinned to the current curriculum version (§5.9)
 * and the document is applied as a diff keyed by block id, in the exact
 * order of §5.5: kept blocks are updated in place (they may move between
 * variants and keep their lineage), new blocks are inserted with a
 * server-issued lineage, missing blocks are deleted.
 *
 * Phase 4 (spec §5.4): check questions (steps 1a, 8b, 8c; CheckQuestionWriter)
 * and pre-made slides (step 8d; SlideWriter), each applied only when its key
 * is present. Slide visuals and narration are media references like block
 * media; a referenced Lottie must still pass the current validator
 * (StoredLottieCheck, resolved lazily and only when one is referenced).
 *
 * Phase 5 (spec §5.2, D-202, D-203): every misconception the document
 * names must be declared in the current curriculum version (the pin this
 * save sets), and a practice target must equal the target of every
 * published, superseded or withdrawn version of the content. The draft's
 * links and target are detached in step 1b and re-attached in steps 8c′
 * and 8c″ (MisconceptionLinks) against the new pin.
 */
final class SaveContentDocument
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly ContentLocks $locks,
        private readonly ContentJournal $journal,
        private readonly CheckQuestionWriter $checks,
        private readonly SlideWriter $slides,
        private readonly MisconceptionLinks $links,
    ) {}

    public function handle(User $actor, string $versionId, int $expectedVersion, ContentDocument $document): ContentVersion
    {
        return $this->journal->guarded($actor, $versionId, fn (): ContentVersion => $this->transaction->run(function () use ($actor, $versionId, $expectedVersion, $document): ContentVersion {
            $this->locks->recheck($actor, PermissionKey::PlatformContentAuthor);
            $this->locks->curriculum(ContentLocks::ownersOf($versionId)['curriculum_id']);
            $version = $this->locks->version($versionId);
            ContentLocks::assertAuthor($version, $actor);
            ContentLocks::assertStatus($version, ContentVersionStatus::Draft);
            ContentLocks::assertVersion($version, $expectedVersion);

            $existing = DB::table('content_blocks')->where('content_version_id', $version->id)->get(['id', 'type'])->pluck('type', 'id')->all();
            $current = AnchorMapper::current($version->curriculum_id, lock: true) ?? throw new RefusedRequest(ApiErrorCode::CurriculumVersionNoPublished, 422);
            $chosenTopic = $this->validate($version, $document, $existing, $current->id);
            $this->assertMedia($document);

            // 1a. Question to concept links reference the concepts deleted below.
            $detached = $this->checks->detachConcepts($version);

            // 1b. Misconception links and the practice target reference the
            // options, the concepts and the pin rewritten below (Phase 5).
            $detachedLinks = $this->links->detach($version);

            // Re-pin to the current curriculum version (§5.9).
            $topic = null;
            $exercise = null;

            if ($version->anchor === ContentAnchor::Topic) {
                $topic = AnchorMapper::mapTopic((string) $chosenTopic, $current->id)
                    ?? throw new RefusedRequest(ApiErrorCode::ContentVersionAnchorUnavailable, 422, ['field' => 'curriculum_topic_id']);
                $exercise = AnchorMapper::mapExercise($document->exerciseId, $topic);
            }

            $concepts = AnchorMapper::keepConcepts($document->conceptIds, $current->id);

            if ($version->anchor === ContentAnchor::Concept && $concepts === []) {
                throw new RefusedRequest(ApiErrorCode::ContentVersionAnchorUnavailable, 422, ['field' => 'learning_concept_ids']);
            }

            $now = now();

            // 2–4. The pin, the anchors and the concepts.
            DB::table('content_version_concepts')->where('content_version_id', $version->id)->delete();
            $version->forceFill([
                'curriculum_version_id' => $current->id,
                'curriculum_topic_id' => $topic,
                'curriculum_exercise_id' => $exercise,
                'page_start' => $document->pageStart,
                'page_end' => $document->pageEnd,
                'estimated_minutes' => $document->estimatedMinutes,
            ])->save();
            DB::table('content_version_concepts')->insert(array_map(fn (string $id): array => [
                'content_version_id' => $version->id, 'curriculum_version_id' => $current->id, 'learning_concept_id' => $id, 'created_at' => $now,
            ], $concepts));

            // 5–8. Blocks and their translations.
            $this->applyBlocks($version, $document, $existing, $now);

            // 8b–8d. Check questions, their concept links and pre-made slides.
            $applied = $document->checkQuestions === null ? null : $this->checks->apply($version, $document->checkQuestions, $now);
            $this->checks->attachConcepts($version, $applied === null ? $detached : $applied['concepts'], $concepts, $now);

            // 8c′ and 8c″. Misconception links and the practice target, against the new pin (Phase 5).
            $this->links->attach($version, $applied === null ? $detachedLinks['links'] : MisconceptionLinks::fromDocument((array) $document->checkQuestions, $applied), $now);
            $this->links->attachTarget($version, $document->practiceTargetPresent ? $document->practiceTarget : $detachedLinks['target'], $now);

            $this->slides->apply($version, $document->slides, $now);

            // 9. Version texts; version + 1.
            foreach (['bn', 'en'] as $locale) {
                if ($document->title[$locale] === null) {
                    DB::table('content_version_translations')->where('content_version_id', $version->id)->where('locale', $locale)->delete();
                } else {
                    DB::table('content_version_translations')->upsert(
                        [['content_version_id' => $version->id, 'locale' => $locale, 'title' => $document->title[$locale], 'summary' => $document->summary[$locale], 'created_at' => $now, 'updated_at' => $now]],
                        ['content_version_id', 'locale'],
                        ['title', 'summary', 'updated_at'],
                    );
                }
            }

            $version->forceFill(['version' => $version->version + 1])->save();
            $this->journal->saved(
                $actor,
                $version,
                count($document->blocks()),
                $document->locales(),
                DB::table('content_check_questions')->where('content_version_id', $version->id)->count(),
                DB::table('content_slides')->where('content_version_id', $version->id)->count(),
            );

            return $version;
        }));
    }

    /**
     * The checks that need the database (§5.3 step 6), all reported at once
     * with their field paths. Returns the chosen topic.
     *
     * @param  array<string, string>  $existing  block type by id
     */
    private function validate(ContentVersion $version, ContentDocument $document, array $existing, string $currentId): ?string
    {
        $errors = [];

        foreach ($document->blocks() as $block) {
            if ($block['id'] === null) {
                continue;
            }

            if (! isset($existing[$block['id']])) {
                $errors[$block['path'].'.id'][] = BlockSchema::message('exists', 'id');
            } elseif ($existing[$block['id']] !== $block['type']->value) {
                $errors[$block['path'].'.type'][] = (string) __('content.validation.type_changed');
            }
        }

        $this->validateQuestions($version, $document, $errors);
        $this->validateSlides($version, $document, $errors);
        $this->validateMisconceptions($version, $document, $currentId, $errors);

        $pins = [$version->curriculum_version_id, $currentId];
        $topic = null;

        if ($version->anchor === ContentAnchor::Topic) {
            if ($document->topicId === null) {
                $errors['curriculum_topic_id'][] = BlockSchema::message('required', 'curriculum_topic_id');
            } else {
                $topic = AnchorMapper::topicOf($document->topicId, $pins);

                if ($topic === null) {
                    $errors['curriculum_topic_id'][] = BlockSchema::message('exists', 'curriculum_topic_id');
                }
            }

            if ($document->exerciseId !== null && $topic !== null && AnchorMapper::exerciseOf($document->exerciseId, $topic->id) === null) {
                $errors['curriculum_exercise_id'][] = BlockSchema::message('exists', 'curriculum_exercise_id');
            }
        } else {
            if ($document->topicId !== null) {
                $errors['curriculum_topic_id'][] = BlockSchema::message('prohibited', 'curriculum_topic_id');
            }

            if ($document->exerciseId !== null) {
                $errors['curriculum_exercise_id'][] = BlockSchema::message('prohibited', 'curriculum_exercise_id');
            }
        }

        $known = AnchorMapper::conceptsOf($pins);

        foreach ($document->conceptIds as $index => $id) {
            if (! isset($known[$id])) {
                $errors['learning_concept_ids.'.$index][] = BlockSchema::message('exists', 'learning_concept_ids');
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $topic?->id;
    }

    /**
     * Question, option and item ids must belong to this version and their
     * question; a kept question keeps its type (spec §5.1).
     *
     * @param  array<string, list<string>>  $errors
     */
    private function validateQuestions(ContentVersion $version, ContentDocument $document, array &$errors): void
    {
        if ($document->checkQuestions === null || $document->checkQuestions === []) {
            return;
        }

        $questions = DB::table('content_check_questions')->where('content_version_id', $version->id)->pluck('type', 'id')->all();
        $ids = array_keys($questions);
        $options = $ids === [] ? [] : DB::table('content_check_options')->whereIn('content_check_question_id', $ids)->pluck('content_check_question_id', 'id')->all();
        $items = $ids === [] ? [] : DB::table('content_check_items')->whereIn('content_check_question_id', $ids)->pluck('content_check_question_id', 'id')->all();

        foreach ($document->checkQuestions as $question) {
            $id = $question['id'];

            if ($id !== null && ! isset($questions[$id])) {
                $errors[$question['path'].'.id'][] = BlockSchema::message('exists', 'id');
                $id = null;
            } elseif ($id !== null && $questions[$id] !== $question['type']->value) {
                $errors[$question['path'].'.type'][] = (string) __('content.validation.check_type_changed');
            }

            foreach ([[$question['options'], $options], [$question['items'], $items]] as [$children, $owners]) {
                foreach ($children as $child) {
                    if ($child['id'] !== null && ($id === null || ($owners[$child['id']] ?? null) !== $id)) {
                        $errors[$child['path'].'.id'][] = BlockSchema::message('exists', 'id');
                    }
                }
            }
        }
    }

    /**
     * Phase 5 (spec §5.2): every misconception a link or the practice target
     * names must be declared in the current curriculum version, which this
     * save pins; a practice target equals the target of every published,
     * superseded or withdrawn version of the same content.
     *
     * @param  array<string, list<string>>  $errors
     */
    private function validateMisconceptions(ContentVersion $version, ContentDocument $document, string $currentId, array &$errors): void
    {
        $references = $document->misconceptionReferences();

        if ($references !== []) {
            $declared = array_flip(MisconceptionLinks::catalogue($currentId));

            foreach ($references as $reference) {
                if (! isset($declared[$reference['id']])) {
                    $errors[$reference['path']][] = (string) __('content.validation.misconception_unknown');
                }
            }
        }

        if (! $document->practiceTargetPresent) {
            return;
        }

        $fixed = DB::table('content_practice_targets as t')
            ->join('content_versions as v', 'v.id', '=', 't.content_version_id')
            ->where('v.content_id', $version->content_id)
            ->whereIn('v.status', [ContentVersionStatus::Published->value, ContentVersionStatus::Superseded->value, ContentVersionStatus::Withdrawn->value])
            ->distinct()
            ->pluck('t.learning_misconception_id')
            ->map(fn (mixed $id): string => (string) $id)
            ->all();

        foreach ($fixed as $target) {
            if ($target !== $document->practiceTarget) {
                $errors['practice_target'][] = (string) __('content.validation.practice_target_fixed');

                return;
            }
        }
    }

    /**
     * Slide ids must belong to this version and keep their type. When the
     * document has no `slides`, the stored slides stay, so a variant that
     * has stored slides cannot receive blocks (spec §5.1).
     *
     * @param  array<string, list<string>>  $errors
     */
    private function validateSlides(ContentVersion $version, ContentDocument $document, array &$errors): void
    {
        if ($document->slides === null) {
            $stored = DB::table('content_slides')->where('content_version_id', $version->id)->distinct()->pluck('variant')->all();

            foreach ($stored as $variant) {
                if (($document->variants[$variant] ?? []) !== []) {
                    $errors['variants.'.$variant][] = (string) __('content.validation.variant_mixed');
                }
            }

            return;
        }

        $slides = $document->slideList();

        if ($slides === []) {
            return;
        }

        $existing = DB::table('content_slides')->where('content_version_id', $version->id)->pluck('type', 'id')->all();

        foreach ($slides as $slide) {
            if ($slide['id'] === null) {
                continue;
            }

            if (! isset($existing[$slide['id']])) {
                $errors[$slide['path'].'.id'][] = BlockSchema::message('exists', 'id');
            } elseif ($existing[$slide['id']] !== $slide['type']->value) {
                $errors[$slide['path'].'.type'][] = (string) __('content.validation.slide_type_changed');
            }
        }
    }

    /**
     * Every referenced media must exist, be stored and be of its slot's
     * kind; the rows are locked shared. Then the stored bytes of every
     * referenced Lottie must pass the current validator (spec §5.9).
     */
    private function assertMedia(ContentDocument $document): void
    {
        $references = $document->mediaReferences();
        $rows = $this->locks->media(array_column($references, 'id'));
        $lottie = [];

        foreach ($references as $reference) {
            $row = $rows->get($reference['id']);

            if ($row === null || $row->status !== MediaStatus::Stored || $row->kind !== $reference['kind']) {
                throw new RefusedRequest(ApiErrorCode::MediaUnavailable, 422, ['media_id' => $reference['id'], 'field' => $reference['field']]);
            }

            if ($row->kind === MediaKind::Lottie) {
                $lottie[] = ['id' => $reference['id'], 'field' => $reference['field']];
            }
        }

        if ($lottie !== []) {
            app(StoredLottieCheck::class)->assert($lottie);
        }
    }

    /**
     * @param  array<string, string>  $existing
     */
    private function applyBlocks(ContentVersion $version, ContentDocument $document, array $existing, Carbon $now): void
    {
        $blocks = $document->blocks();
        $kept = array_filter(array_column($blocks, 'id'));
        $removed = array_values(array_diff(array_keys($existing), $kept));

        // 5. Blocks absent from the document, translations first.
        if ($removed !== []) {
            DB::table('content_block_translations')->whereIn('content_block_id', $removed)->delete();
            DB::table('content_blocks')->whereIn('id', $removed)->delete();
        }

        $new = [];
        $ids = [];

        foreach ($blocks as $index => $block) {
            $fields = [
                'variant' => $block['variant'],
                'position' => $block['position'],
                'settings' => json_encode((object) $block['settings'], self::JSON),
                'image_media_id' => $block['image_media_id'],
                'image_media_kind' => $block['image_media_id'] === null ? null : 'image',
                'updated_at' => $now,
            ];

            if ($block['id'] !== null) {
                // 6. Kept blocks: variant, position, settings and media; the type never changes.
                DB::table('content_blocks')->where('id', $block['id'])->update($fields);
                $ids[$index] = $block['id'];
            } else {
                // 7. New blocks with a server-issued id and lineage.
                $ids[$index] = strtolower((string) Str::ulid());
                $new[] = [
                    'id' => $ids[$index], 'content_version_id' => $version->id, 'lineage_id' => strtolower((string) Str::ulid()),
                    'type' => $block['type']->value, ...$fields, 'created_at' => $now,
                ];
            }
        }

        foreach (array_chunk($new, 200) as $chunk) {
            DB::table('content_blocks')->insert($chunk);
        }

        // 8. Translations per language: a body is upserted, null deletes the row.
        $upserts = [];

        foreach ($blocks as $index => $block) {
            foreach (['bn', 'en'] as $locale) {
                $translation = $block['translations'][$locale];

                if ($translation === null) {
                    DB::table('content_block_translations')->where('content_block_id', $ids[$index])->where('locale', $locale)->delete();

                    continue;
                }

                $upserts[] = [
                    'content_block_id' => $ids[$index],
                    'block_type' => $block['type']->value,
                    'locale' => $locale,
                    'body' => json_encode((object) $translation['body'], self::JSON),
                    'audio_media_id' => $translation['audio_media_id'],
                    'audio_media_kind' => $translation['audio_media_id'] === null ? null : 'audio',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($upserts, 200) as $chunk) {
            DB::table('content_block_translations')->upsert($chunk, ['content_block_id', 'locale'], ['body', 'audio_media_id', 'audio_media_kind', 'updated_at']);
        }
    }
}
