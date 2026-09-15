<?php

namespace App\Modules\Institute\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Actions\UpdateInstituteFeature;
use App\Modules\Institute\Http\Requests\UpdateInstituteFeatureRequest;
use App\Modules\Institute\Http\Resources\InstituteFeaturePresenter;
use App\Modules\Institute\Models\Institute;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Global Admin feature settings per institute. Route values are read by name.
 */
final class AdminInstituteFeatureController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        Gate::authorize(PermissionKey::PlatformInstituteFeaturesView->value);

        return $this->features((string) $request->route('institute'));
    }

    public function update(UpdateInstituteFeatureRequest $request, UpdateInstituteFeature $action): JsonResponse
    {
        /** @var User $admin */
        $admin = $request->user();
        $institute = (string) $request->route('institute');

        $feature = FeatureKey::tryFrom((string) $request->route('feature')) ?? throw new NotFoundHttpException;

        $action->handle($admin, $institute, $feature, $request->enabled(), $request->version(), $request->reason());

        return $this->features($institute);
    }

    private function features(string $institute): JsonResponse
    {
        return response()->json(['data' => InstituteFeaturePresenter::forPlatform(Institute::query()->findOrFail($institute))]);
    }
}
