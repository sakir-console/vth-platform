<?php

namespace App\Modules\IdentityAccess\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\CreateContentStaffAccount;
use App\Modules\IdentityAccess\Actions\UpdateContentStaffRoles;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Http\Requests\ContentStaffListRequest;
use App\Modules\IdentityAccess\Http\Requests\CreateContentStaffRequest;
use App\Modules\IdentityAccess\Http\Requests\UpdateContentStaffRolesRequest;
use App\Modules\IdentityAccess\Http\Resources\ContentStaffPresenter;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Support\ContentStaffRevision;
use App\Support\Api\PageResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Global Admin management of content-staff accounts. A temporary password
 * appears only in the response that created it, which must not be cached.
 * Route values are read by name.
 */
final class ContentStaffController extends Controller
{
    private const NO_STORE = ['Cache-Control' => 'no-store, private', 'Pragma' => 'no-cache'];

    public function index(ContentStaffListRequest $request): JsonResponse
    {
        $contentRoles = array_map(fn (RoleKey $role) => $role->value, RoleKey::contentRoles());
        $roleHeld = fn (array $keys, bool $activeOnly) => fn (QueryBuilder $query) => $query
            ->select('id')
            ->from('platform_role_assignments')
            ->whereColumn('platform_role_assignments.user_id', 'users.id')
            ->when($activeOnly, fn (QueryBuilder $query) => $query->whereNull('revoked_at'))
            ->whereIn('role_id', fn ($roles) => $roles->select('id')->from('roles')->where('scope', AccessScope::Platform->value)->whereIn('key', $keys));

        $page = User::query()
            ->whereExists($roleHeld($contentRoles, false))
            ->whereNotExists($roleHeld([RoleKey::GlobalAdmin->value], false))
            ->when($request->status() === 'active', fn (Builder $query) => $query->whereExists($roleHeld($contentRoles, true)))
            ->when($request->status() === 'revoked', fn (Builder $query) => $query->whereNotExists($roleHeld($contentRoles, true)))
            ->when($request->search(), fn (Builder $query, string $term) => $query->where('display_name', 'like', $term))
            ->with('identities')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->perPage())
            ->withQueryString();

        $rows = ContentStaffRevision::assignments(array_map(fn (User $user) => $user->id, $page->items()))
            ->with('grantedBy')
            ->get()
            ->groupBy('user_id');

        return PageResponse::json($page, fn (User $user): array => ContentStaffPresenter::member($user, $rows->get($user->id, collect())));
    }

    public function store(CreateContentStaffRequest $request, CreateContentStaffAccount $create): JsonResponse
    {
        [$user, $password, $expiresAt] = $create->handle(
            $this->user($request),
            $request->currentPassword(),
            $request->displayName(),
            $request->email(),
            $request->roles(),
            $request->locale(),
        );

        return response()->json(['data' => ContentStaffPresenter::created($user, $password, $expiresAt)], 201, self::NO_STORE);
    }

    public function update(UpdateContentStaffRolesRequest $request, UpdateContentStaffRoles $update): JsonResponse
    {
        $target = $update->handle(
            $this->user($request),
            $request->currentPassword(),
            (string) $request->route('staffUser'),
            $request->revision(),
            $request->changes(),
        );

        return response()->json(['data' => ContentStaffPresenter::forUser($target->refresh())]);
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
