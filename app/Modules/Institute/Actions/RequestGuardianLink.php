<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * A guardian asks an institute to link them to a student username. The
 * username is never looked up here: the outcome and the response are the same
 * whether or not such a student exists, so a request cannot be used to probe
 * accounts. An Institute Admin resolves and verifies it. One unresolved
 * request per guardian, institute and username (open_request_key).
 */
final class RequestGuardianLink
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly AssignAccountRole $roles,
        private readonly AuditRecorder $audit,
        private readonly InstituteFeatures $features,
    ) {}

    public function handle(User $guardian, string $instituteId, string $username, string $relationship): GuardianStudentLink
    {
        try {
            return $this->transaction->run(function () use ($guardian, $instituteId, $username, $relationship): GuardianStudentLink {
                $locked = StudentGuardianGuard::lockUsers($guardian->id)->firstOrFail();
                StudentGuardianGuard::refuseStudentAccount($locked);

                $institute = InstructorApplicationGuard::lockInstitute($instituteId);

                if ($institute === null || ! InstructorApplicationGuard::isEligible($institute)) {
                    throw ValidationException::withMessages(['requested_institute_id' => [__('guardians.validation.institute_unavailable')]]);
                }

                $this->features->require($institute->id, FeatureKey::GuardianLinks);

                $open = GuardianStudentLink::query()
                    ->where('guardian_user_id', $guardian->id)
                    ->where('origin', GuardianLinkOrigin::GuardianRequest)
                    ->where('status', GuardianLinkStatus::PendingVerification)
                    ->get(['institute_id', 'requested_student_username']);

                if ($open->contains(fn (GuardianStudentLink $link) => $link->institute_id === $institute->id && $link->requested_student_username === $username)) {
                    throw new RefusedRequest(ApiErrorCode::GuardianLinkDuplicateRequest, 422);
                }

                $max = (int) config('vth.guardians.max_open_link_requests');

                if ($open->count() >= $max) {
                    throw new RefusedRequest(ApiErrorCode::GuardianLinkLimitReached, 422, ['max_open_link_requests' => $max]);
                }

                $link = new GuardianStudentLink;
                $link->forceFill([
                    'guardian_user_id' => $guardian->id,
                    'student_user_id' => null,
                    'institute_id' => $institute->id,
                    'origin' => GuardianLinkOrigin::GuardianRequest,
                    'status' => GuardianLinkStatus::PendingVerification,
                    'relationship' => $relationship,
                    'is_primary' => false,
                    'requested_student_username' => $username,
                    'linked_by_user_id' => $guardian->id,
                    'version' => 1,
                ])->save();

                $this->audit->record('guardian_link.requested', $locked, 'guardian_link', $link->id, [], $institute->id);
                $this->roles->handle($locked, RoleKey::Guardian, null);

                return $link;
            });
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::GuardianLinkDuplicateRequest, 422);
        }
    }
}
