<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Actions\CreateContent;
use App\Modules\Content\Actions\CreateContentVersion;
use App\Modules\Content\Enums\ContentVersionStatus;
use App\Modules\Content\Http\Requests\ContentListRequest;
use App\Modules\Content\Http\Requests\StoreContentRequest;
use App\Modules\Content\Http\Requests\StoreContentVersionRequest;
use App\Modules\Content\Http\Resources\ContentPresenter;
use App\Modules\Content\Http\Resources\ContentVersionPresenter;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\ContentVersion;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\PageResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The Studio lessons (routes 17–19): the list with its per-lesson status
 * filters and orders, a new lesson with its first draft, and a new draft of
 * an existing lesson.
 */
final class ContentController extends Controller
{
    /** The latest version that is not discarded (the latest one if all are). */
    private const LATEST = "(select x.id from content_versions x where x.content_id = contents.id order by x.status = 'discarded' asc, x.version_number desc limit 1)";

    public function index(ContentListRequest $request): JsonResponse
    {
        $viewer = $this->user($request);
        $status = $request->status();
        $open = [ContentVersionStatus::Draft->value, ContentVersionStatus::InReview->value];
        $versionsWith = fn (array $statuses) => fn (QueryBuilder $query) => $query->selectRaw('1')->from('content_versions as s')
            ->whereColumn('s.content_id', 'contents.id')->whereIn('s.status', $statuses);

        $query = Content::query()
            ->select('contents.*')
            ->selectRaw('latest.id as latest_version_id')
            ->join('content_versions as latest', 'latest.id', '=', DB::raw(self::LATEST))
            ->when($request->curriculumId() !== null, fn (Builder $query) => $query->where('contents.curriculum_id', $request->curriculumId()))
            ->when($request->kind() !== null, fn (Builder $query) => $query->where('contents.kind', $request->kind()?->value))
            ->when($request->anchor() !== null, fn (Builder $query) => $query->where('contents.anchor', $request->anchor()?->value))
            ->when($request->search() !== null, fn (Builder $query) => $query->whereExists(fn (QueryBuilder $sub) => $sub->selectRaw('1')
                ->from('content_version_translations as t')
                ->whereColumn('t.content_version_id', 'latest.id')
                ->where('t.title', 'like', $request->search())));

        match ($status) {
            'published' => $query->whereExists($versionsWith([ContentVersionStatus::Published->value])),
            'open' => $query->whereExists($versionsWith($open)),
            'draft', 'in_review' => $query->whereExists($versionsWith([$status])),
            'withdrawn' => $query->whereNotExists($versionsWith([ContentVersionStatus::Published->value]))
                ->where('latest.status', ContentVersionStatus::Withdrawn->value),
            default => null,
        };

        if ($request->sortBySubmission()) {
            $query->orderByRaw("(select o.submitted_at from content_versions o where o.content_id = contents.id and o.status = 'in_review' limit 1) asc")
                ->orderBy('contents.id');
        } else {
            $query->orderByDesc('latest.updated_at')->orderByDesc('contents.id');
        }

        $page = $query->with('curriculum')->paginate($request->perPage())->withQueryString();
        $current = DB::table('curriculum_versions')->where('status', 'published')
            ->whereIn('curriculum_id', collect($page->items())->pluck('curriculum_id')->unique()->all())
            ->pluck('id', 'curriculum_id')->all();

        return PageResponse::json($page, fn (Content $content): array => ContentPresenter::row(
            $content,
            (string) $content->getAttribute('latest_version_id'),
            $viewer,
            $current[$content->curriculum_id] ?? null,
        ));
    }

    public function store(StoreContentRequest $request, CreateContent $create): JsonResponse
    {
        $version = $create->handle(
            $this->user($request),
            $request->curriculumId(),
            $request->kind(),
            $request->anchor(),
            $request->topicId(),
            $request->exerciseId(),
            $request->conceptIds(),
            $request->title(),
        );

        return $this->detail($request, $version, 201);
    }

    public function storeVersion(StoreContentVersionRequest $request, CreateContentVersion $create): JsonResponse
    {
        $version = $create->handle($this->user($request), strtolower((string) $request->route('content')), $request->topicId());

        return $this->detail($request, $version, 201);
    }

    private function detail(Request $request, ContentVersion $version, int $status): JsonResponse
    {
        $fresh = ContentVersion::query()->findOrFail($version->id);

        return response()->json(['data' => ContentVersionPresenter::detail($fresh, $this->user($request))], $status);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
