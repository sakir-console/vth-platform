<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Actions\DiscardContentVersion;
use App\Modules\Content\Actions\ReviewContentVersion;
use App\Modules\Content\Actions\SaveContentDocument;
use App\Modules\Content\Actions\SubmitContentVersion;
use App\Modules\Content\Actions\WithdrawContentVersion;
use App\Modules\Content\Enums\ContentAnchor;
use App\Modules\Content\Http\Requests\ContentEventsRequest;
use App\Modules\Content\Http\Requests\ContentPreviewRequest;
use App\Modules\Content\Http\Requests\ContentVersionTransitionRequest;
use App\Modules\Content\Http\Requests\DiscardContentVersionRequest;
use App\Modules\Content\Http\Requests\RequestContentChangesRequest;
use App\Modules\Content\Http\Requests\SaveContentDocumentRequest;
use App\Modules\Content\Http\Requests\WithdrawContentVersionRequest;
use App\Modules\Content\Http\Resources\CheckQuestionPresenter;
use App\Modules\Content\Http\Resources\ContentPresenter;
use App\Modules\Content\Http\Resources\ContentVersionPresenter;
use App\Modules\Content\Http\Resources\DeliveryPresenter;
use App\Modules\Content\Http\Resources\MediaPresenter;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\Content\Models\ContentVersionEvent;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Support\ContentSnapshot;
use App\Modules\Curriculum\Models\CurriculumExercise;
use App\Modules\Curriculum\Models\CurriculumTopic;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\PageResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Lesson versions (routes 20–28): the detail, the whole-document save, the
 * review transitions, the history and the preview. Every write answers the
 * version detail as the actor now sees it.
 */
final class ContentVersionController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformContentView->value);

        return $this->detail($request, $this->find($request));
    }

    public function document(SaveContentDocumentRequest $request, SaveContentDocument $save): JsonResponse
    {
        return $this->detail($request, $save->handle($this->user($request), $this->id($request), $request->version(), $request->document()));
    }

    public function submit(ContentVersionTransitionRequest $request, SubmitContentVersion $submit): JsonResponse
    {
        return $this->detail($request, $submit->handle($this->user($request), $this->id($request), $request->version()));
    }

    public function requestChanges(RequestContentChangesRequest $request, ReviewContentVersion $review): JsonResponse
    {
        return $this->detail($request, $review->requestChanges($this->user($request), $this->id($request), $request->version(), $request->message()));
    }

    public function publish(ContentVersionTransitionRequest $request, ReviewContentVersion $review): JsonResponse
    {
        return $this->detail($request, $review->publish($this->user($request), $this->id($request), $request->version()));
    }

    public function withdraw(WithdrawContentVersionRequest $request, WithdrawContentVersion $withdraw): JsonResponse
    {
        return $this->detail($request, $withdraw->handle($this->user($request), $this->id($request), $request->version(), $request->reason()));
    }

    public function discard(DiscardContentVersionRequest $request, DiscardContentVersion $discard): JsonResponse
    {
        return $this->detail($request, $discard->handle($this->user($request), $this->id($request), $request->version(), $request->reason()));
    }

    public function events(ContentEventsRequest $request): JsonResponse
    {
        $version = $this->find($request);
        $page = ContentVersionEvent::query()
            ->where('content_version_id', $version->id)
            ->with('actor')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return PageResponse::json($page, fn (ContentVersionEvent $event): array => ContentVersionPresenter::event($event));
    }

    /**
     * The lesson as a learner would see it, in any status (LessonPreview);
     * the textbook reference comes from the version's own pin. Staff also
     * see the check questions with their answers, in the lesson's language.
     */
    public function preview(ContentPreviewRequest $request): JsonResponse
    {
        $version = $this->find($request)->load(['content', 'curriculumVersion']);
        $locale = $request->requestedLocale();
        $textbook = $version->anchor === ContentAnchor::Concept ? null : DeliveryPresenter::textbook(
            $version->curriculumVersion,
            $version->curriculum_topic_id === null ? null : CurriculumTopic::query()->find($version->curriculum_topic_id),
            $version->curriculum_exercise_id === null ? null : CurriculumExercise::query()->find($version->curriculum_exercise_id),
            $version->page_start,
            $version->page_end,
            $locale,
        );

        $snapshot = ContentSnapshot::load($version);
        $catalogue = ContentVersionPresenter::catalogueById($version->curriculum_version_id);
        $delivery = DeliveryPresenter::lesson(
            $version,
            $locale,
            $textbook,
            fn (MediaAsset $asset): string => MediaPresenter::url($asset),
            $snapshot,
        );

        return response()->json(['data' => [
            ...$delivery,
            'check_questions' => CheckQuestionPresenter::preview(
                $snapshot['check_questions'],
                $delivery['locale'],
                ContentPresenter::concepts(array_values(array_filter(array_unique(array_column($snapshot['check_questions'], 'learning_concept_id')))), $version->curriculum_version_id),
                $catalogue,
            ),
            // Phase 5 (spec §7.3): the practice set's target, in the preview's language.
            'practice_target' => ContentVersionPresenter::previewTarget($snapshot['practice_target'], $catalogue, $delivery['locale']),
        ]]);
    }

    private function detail(Request $request, ContentVersion $version, int $status = 200): JsonResponse
    {
        $fresh = ContentVersion::query()->findOrFail($version->id);

        return response()->json(['data' => ContentVersionPresenter::detail($fresh, $this->user($request))], $status);
    }

    private function find(Request $request): ContentVersion
    {
        return ContentVersion::query()->find($this->id($request)) ?? throw new NotFoundHttpException;
    }

    private function id(Request $request): string
    {
        return strtolower((string) $request->route('contentVersion'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
