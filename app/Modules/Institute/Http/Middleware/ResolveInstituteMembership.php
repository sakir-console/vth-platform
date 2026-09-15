<?php

namespace App\Modules\Institute\Http\Middleware;

use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\InstituteAccess;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Closure;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves the {institute} path segment against the signed-in user's own
 * memberships on every request. Institutes the user does not belong to
 * answer 404 without revealing whether they exist; a membership that is no
 * longer usable (suspended or revoked membership, inactive institute)
 * answers 403 institute.membership_inactive. Effective permissions (role
 * defaults, delegated grants, enabled features) are evaluated per request.
 */
final class ResolveInstituteMembership
{
    public function __construct(
        private readonly InstituteAccess $access,
        private readonly Container $container,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $membership = $user instanceof User ? $this->access->membership($user, (string) $request->route('institute')) : null;

        if ($membership === null) {
            throw new NotFoundHttpException;
        }

        /** @var User $user */
        if (! $this->access->isUsable($user, $membership)) {
            throw new RefusedRequest(ApiErrorCode::MembershipInactive, 403);
        }

        $access = $this->access->evaluate($membership);

        $this->container->instance(CurrentInstitute::class, new CurrentInstitute(
            $membership->institute,
            $membership,
            $access->permissions,
            $access->paused,
        ));

        return $next($request);
    }
}
