<?php

namespace App\Modules\Content\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Content\Actions\UploadMediaAsset;
use App\Modules\Content\Enums\MediaStatus;
use App\Modules\Content\Http\Requests\MediaListRequest;
use App\Modules\Content\Http\Requests\UploadMediaRequest;
use App\Modules\Content\Http\Resources\MediaPresenter;
use App\Modules\Content\Media\MediaStream;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Support\Api\PageResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The private media library of the Studio (routes 29–31): the stored
 * assets, uploads, and the authorised stream. Uploading reservations are
 * never listed or streamed.
 */
final class MediaAssetController extends Controller
{
    public function index(MediaListRequest $request): JsonResponse
    {
        $kind = $request->kind();
        $search = $request->search();
        $page = MediaAsset::query()
            ->where('status', MediaStatus::Stored)
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind))
            ->when($search !== null, fn ($query) => $query->where('label', 'like', $search))
            ->with('uploadedBy')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        return PageResponse::json($page, fn (MediaAsset $asset): array => MediaPresenter::asset($asset));
    }

    public function store(UploadMediaRequest $request, UploadMediaAsset $upload): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $asset = $upload->handle($user, $request->inspected(), $request->label());

        return response()->json(['data' => MediaPresenter::asset($asset->refresh())], 201);
    }

    public function file(Request $request): Response
    {
        Gate::authorize(PermissionKey::PlatformContentView->value);

        $asset = MediaAsset::query()
            ->whereKey(strtolower((string) $request->route('mediaAsset')))
            ->where('status', MediaStatus::Stored)
            ->first() ?? throw new NotFoundHttpException;

        return MediaStream::response($asset, $request);
    }
}
