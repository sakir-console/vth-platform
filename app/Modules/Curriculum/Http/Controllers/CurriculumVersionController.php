<?php

namespace App\Modules\Curriculum\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Curriculum\Actions\CreateCurriculumVersion;
use App\Modules\Curriculum\Actions\DiscardCurriculumVersion;
use App\Modules\Curriculum\Actions\ReviewCurriculumVersion;
use App\Modules\Curriculum\Actions\SaveCurriculumDocument;
use App\Modules\Curriculum\Actions\SubmitCurriculumVersion;
use App\Modules\Curriculum\Http\Requests\CurriculumEventsRequest;
use App\Modules\Curriculum\Http\Requests\DiscardCurriculumVersionRequest;
use App\Modules\Curriculum\Http\Requests\PublishCurriculumVersionRequest;
use App\Modules\Curriculum\Http\Requests\RequestCurriculumChangesRequest;
use App\Modules\Curriculum\Http\Requests\SaveCurriculumDocumentRequest;
use App\Modules\Curriculum\Http\Requests\StoreCurriculumVersionRequest;
use App\Modules\Curriculum\Http\Requests\SubmitCurriculumVersionRequest;
use App\Modules\Curriculum\Http\Resources\CurriculumPresenter;
use App\Modules\Curriculum\Models\CurriculumVersion;
use App\Modules\Curriculum\Models\CurriculumVersionEvent;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\PageResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Curriculum versions (routes 7–14): the draft, its whole-document save,
 * the review transitions and the history. Every write answers the version
 * detail as the actor now sees it.
 */
final class CurriculumVersionController extends Controller
{
    public function store(StoreCurriculumVersionRequest $request, CreateCurriculumVersion $create): JsonResponse
    {
        $version = $create->handle($this->user($request), (string) $request->route('curriculum'), $request->edition(), $request->title(), $request->term());

        return $this->detail($request, $version, 201);
    }

    public function show(Request $request): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformCurriculumView->value);

        return $this->detail($request, $this->find($request));
    }

    public function document(SaveCurriculumDocumentRequest $request, SaveCurriculumDocument $save): JsonResponse
    {
        return $this->detail($request, $save->handle($this->user($request), $this->id($request), $request->version(), $request->document()));
    }

    public function submit(SubmitCurriculumVersionRequest $request, SubmitCurriculumVersion $submit): JsonResponse
    {
        return $this->detail($request, $submit->handle($this->user($request), $this->id($request), $request->version()));
    }

    public function requestChanges(RequestCurriculumChangesRequest $request, ReviewCurriculumVersion $review): JsonResponse
    {
        return $this->detail($request, $review->requestChanges($this->user($request), $this->id($request), $request->version(), $request->message()));
    }

    public function publish(PublishCurriculumVersionRequest $request, ReviewCurriculumVersion $review): JsonResponse
    {
        return $this->detail($request, $review->publish($this->user($request), $this->id($request), $request->version()));
    }

    public function discard(DiscardCurriculumVersionRequest $request, DiscardCurriculumVersion $discard): JsonResponse
    {
        return $this->detail($request, $discard->handle($this->user($request), $this->id($request), $request->version(), $request->reason()));
    }

    public function events(CurriculumEventsRequest $request): JsonResponse
    {
        $version = $this->find($request);
        $page = CurriculumVersionEvent::query()
            ->where('curriculum_version_id', $version->id)
            ->with('actor')
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return PageResponse::json($page, fn (CurriculumVersionEvent $event): array => CurriculumPresenter::event($event));
    }

    private function detail(Request $request, CurriculumVersion $version, int $status = 200): JsonResponse
    {
        $fresh = CurriculumVersion::query()->findOrFail($version->id);

        return response()->json(['data' => CurriculumPresenter::versionDetail($fresh, $this->user($request))], $status);
    }

    private function find(Request $request): CurriculumVersion
    {
        return CurriculumVersion::query()->find($this->id($request)) ?? throw new NotFoundHttpException;
    }

    private function id(Request $request): string
    {
        return strtolower((string) $request->route('curriculumVersion'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
