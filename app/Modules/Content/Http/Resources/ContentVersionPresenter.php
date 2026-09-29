<?php

namespace App\Modules\Content\Http\Resources;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\ContentVersionEvent;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\AnchorMapper;
use App\Modules\Content\Support\ContentProblems;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The ContentVersionDetail and VersionEvent shapes of the pinned contract
 * (spec §7). Staff views carry both languages. Blocks are EditorBlocks: an
 * empty settings map is emitted as `{}`, and an audio body carries its
 * `audio_media_id` (stored in its own column) again. allowed_actions and
 * is_own are hints for the Studio, never authorization.
 *
 * Phase 4 (spec §5.5): `check_questions` (EditorCheckQuestion, with answers)
 * and `slides` (EditorSlide, all five variants) for every status; `media`
 * lists slide media too. A reviewer may withdraw a published or a
 * superseded version (D-173).
 */
final class ContentVersionPresenter
{
    public const HISTORY_ENTRIES = 10;

    public const VERSIONS = 50;

    /**
     * @return array<string, mixed>
     */
    public static function detail(ContentVersion $version, User $viewer): array
    {
        $version->loadMissing(['content.curriculum', 'author', 'publishedBy', 'curriculumVersion']);
        $snapshot = ContentSnapshot::load($version);
        $media = ContentSnapshot::media($snapshot);
        $current = AnchorMapper::current($version->curriculum_id);
        $problems = $version->status === ContentVersionStatus::Draft
            ? ContentProblems::forVersion($version, $snapshot)
            : ['problems' => [], 'problem_count' => 0];
        $exercise = $version->curriculum_exercise_id === null ? null
            : DB::table('curriculum_exercises')->where('id', $version->curriculum_exercise_id)->first(['id', 'lineage_id', 'page_number', 'label']);
        $variants = [];

        foreach ($snapshot['variants'] as $variant => $blocks) {
            $variants[$variant] = array_map(fn (array $block): array => self::block($block), $blocks);
        }

        return [
            'id' => $version->id,
            'content_id' => $version->content_id,
            'version_number' => $version->version_number,
            'status' => $version->status->value,
            'version' => $version->version,
            'kind' => $version->content->kind->value,
            'anchor' => $version->anchor->value,
            'curriculum' => CurriculumPresenter::ref($version->content->curriculum),
            'curriculum_version' => [
                'id' => $version->curriculum_version_id,
                'version_number' => $version->curriculumVersion->version_number,
                'textbook_edition' => $version->curriculumVersion->textbook_edition,
                'is_current' => $current?->id === $version->curriculum_version_id,
            ],
            'topic' => ContentPresenter::topic($version->curriculum_topic_id),
            'exercise' => $exercise === null ? null : [
                'id' => $exercise->id,
                'lineage_id' => $exercise->lineage_id,
                'page_number' => (int) $exercise->page_number,
                'label' => $exercise->label,
            ],
            'concepts' => ContentPresenter::concepts($snapshot['concepts'], $version->curriculum_version_id),
            'page_start' => $version->page_start,
            'page_end' => $version->page_end,
            'estimated_minutes' => $version->estimated_minutes,
            'title' => $snapshot['title'],
            'summary' => $snapshot['summary'],
            'variants' => $variants,
            'check_questions' => array_map(fn (array $question): array => CheckQuestionPresenter::editor($question), $snapshot['check_questions']),
            'slides' => SlidePresenter::editorDeck($snapshot['slides']),
            'media' => $media->values()->map(fn (MediaAsset $asset): array => MediaPresenter::asset($asset))->all(),
            'author' => CurriculumPresenter::staffRef($version->author),
            'is_own' => $version->author_user_id === $viewer->id,
            'source_version_id' => $version->source_version_id,
            'submitted_at' => $version->submitted_at?->toIso8601String(),
            'document_sha256' => $version->document_sha256,
            'published_at' => $version->published_at?->toIso8601String(),
            'published_by' => $version->publishedBy === null ? null : CurriculumPresenter::staffRef($version->publishedBy),
            'withdrawn_at' => $version->withdrawn_at?->toIso8601String(),
            'problems' => $problems['problems'],
            'problem_count' => $problems['problem_count'],
            'allowed_actions' => self::allowedActions($version, $viewer),
            'versions' => ContentVersion::query()->where('content_id', $version->content_id)
                ->orderByDesc('version_number')
                ->limit(self::VERSIONS)
                ->get()
                ->map(fn (ContentVersion $row): array => [
                    'id' => $row->id,
                    'version_number' => $row->version_number,
                    'status' => $row->status->value,
                    'published_at' => $row->published_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
            'history' => self::history($version),
        ];
    }

    /**
     * An EditorBlock of the stored document.
     *
     * @param  array<string, mixed>  $block  a ContentSnapshot block
     * @return array<string, mixed>
     */
    public static function block(array $block): array
    {
        $body = function (?array $translation) use ($block): ?array {
            if ($translation === null) {
                return null;
            }

            $body = $block['type'] === BlockType::Audio->value
                ? [...$translation['body'], 'audio_media_id' => $translation['audio_media_id']]
                : $translation['body'];

            // The JSON column does not keep key order; emit the schema's order.
            return array_replace(array_intersect_key(array_flip(BlockSchema::BODY_KEYS[$block['type']]), $body), $body);
        };

        return [
            'id' => $block['id'],
            'lineage_id' => $block['lineage_id'],
            'type' => $block['type'],
            'settings' => (object) $block['settings'],
            'image_media_id' => $block['image_media_id'],
            'translations' => [
                'bn' => $body($block['translations']['bn']),
                'en' => $body($block['translations']['en']),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(ContentVersionEvent $event): array
    {
        $event->loadMissing('actor');

        return [
            'id' => $event->id,
            'event' => $event->event->value,
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'actor' => CurriculumPresenter::staffRef($event->actor),
            'message' => $event->message,
            'occurred_at' => $event->occurred_at->toIso8601String(),
        ];
    }

    /**
     * @return array{save: bool, submit: bool, request_changes: bool, publish: bool, withdraw: bool, discard: bool, new_version: bool}
     */
    private static function allowedActions(ContentVersion $version, User $viewer): array
    {
        $own = $version->author_user_id === $viewer->id;
        $author = Gate::forUser($viewer)->allows(PermissionKey::PlatformContentAuthor->value);
        $reviewer = Gate::forUser($viewer)->allows(PermissionKey::PlatformContentReview->value);
        $draft = $version->status === ContentVersionStatus::Draft;
        $inReview = $version->status === ContentVersionStatus::InReview;
        $hasOpen = ContentVersion::query()->where('content_id', $version->content_id)
            ->whereIn('status', [ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value])
            ->exists();

        return [
            'save' => $draft && $own && $author,
            'submit' => $draft && $own && $author,
            'request_changes' => $inReview && ! $own && $reviewer,
            'publish' => $inReview && ! $own && $reviewer,
            'withdraw' => in_array($version->status, [ContentVersionStatus::Published, ContentVersionStatus::Superseded], true) && $reviewer,
            'discard' => ($draft && $own && $author) || (($draft || $inReview) && $reviewer),
            'new_version' => $author && ! $hasOpen,
        ];
    }

    /**
     * @return array{entries: list<array<string, mixed>>, total: int}
     */
    private static function history(ContentVersion $version): array
    {
        $entries = ContentVersionEvent::query()
            ->where('content_version_id', $version->id)
            ->with('actor')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(self::HISTORY_ENTRIES)
            ->get();

        return [
            'entries' => $entries->map(fn (ContentVersionEvent $event): array => self::event($event))->values()->all(),
            'total' => ContentVersionEvent::query()->where('content_version_id', $version->id)->count(),
        ];
    }
}
