<?php

namespace App\Modules\Institute\Http\Middleware;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\CurrentGuardianChild;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Resolves the {student} path segment against the signed-in guardian's own
 * links on every request. Without a verified link the child answers 404,
 * whether the link is pending, rejected, revoked or never existed. A verified
 * link also needs the Guardian role permission (403 otherwise) and an active
 * child account, Student membership and institute (403
 * guardian_link.inactive). The Guardian role alone never grants a child.
 */
final class ResolveGuardianChild
{
    public function __construct(private readonly Container $container) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $link = $user instanceof User ? GuardianStudentLink::query()
            ->where('guardian_user_id', $user->id)
            ->where('student_user_id', (string) $request->route('student'))
            ->where('status', GuardianLinkStatus::Verified)
            ->with(['student.identities', 'institute'])
            ->first() : null;

        if ($link === null || $link->student === null) {
            throw new NotFoundHttpException;
        }

        if (! Gate::forUser($user)->allows(PermissionKey::GuardianChildrenView->value)) {
            throw new AuthorizationException;
        }

        $membership = StudentGuardianGuard::usableStudentMembership($link->student, $link->institute_id);

        if ($membership === null) {
            throw new RefusedRequest(ApiErrorCode::GuardianLinkInactive, 403);
        }

        $this->container->instance(CurrentGuardianChild::class, new CurrentGuardianChild($link, $link->student, $membership));

        return $next($request);
    }
}
