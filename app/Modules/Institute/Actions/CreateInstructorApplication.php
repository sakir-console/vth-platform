<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationOrigin;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * A signed-in person applies to teach at an approved institute. The
 * requested institute is only the application's target, never an access
 * context: it is re-validated under lock and grants nothing.
 *
 * The applicant's row is locked, so the open-application limit holds under
 * concurrent requests; the unique index on open_institute_id is the final
 * guard for one open application per institute.
 */
final class CreateInstructorApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordInstructorApplicationTransition $history,
        private readonly InstituteFeatures $features,
    ) {}

    /**
     * @param  array{designation: ?string, applicant_message: ?string}  $values
     */
    public function handle(User $applicant, string $instituteId, array $values): InstructorApplication
    {
        try {
            return $this->transaction->run(fn () => $this->create($applicant, $instituteId, $values));
        } catch (UniqueConstraintViolationException) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationDuplicateOpen, 422);
        }
    }

    /**
     * For use inside an open transaction.
     *
     * @param  array{designation: ?string, applicant_message: ?string}  $values
     */
    public function create(User $applicant, string $instituteId, array $values): InstructorApplication
    {
        // Lock order: users → institutes → instructor_applications.
        User::query()->whereKey($applicant->id)->lockForUpdate()->firstOrFail();
        $institute = InstructorApplicationGuard::lockInstitute($instituteId);

        if ($institute === null || ! InstructorApplicationGuard::isEligible($institute)) {
            throw ValidationException::withMessages(['requested_institute_id' => [__('instructors.validation.institute_unavailable')]]);
        }

        // Registration runs in the same transaction, so a refusal also discards the new account.
        $this->features->require($institute->id, FeatureKey::InstructorOnboarding);

        $membership = InstituteMembership::query()->where('user_id', $applicant->id)->where('institute_id', $institute->id)->with('roles')->first();

        if ($membership !== null && $membership->status !== MembershipStatus::Active) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationMembershipUnavailable, 422);
        }

        if ($membership !== null && $membership->roles->contains('key', RoleKey::Instructor->value)) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationAlreadyInstructor, 422);
        }

        $open = InstructorApplication::query()
            ->where('applicant_user_id', $applicant->id)
            ->whereIn('status', InstructorApplicationStatus::open())
            ->pluck('institute_id');

        if ($open->contains($institute->id)) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationDuplicateOpen, 422);
        }

        $max = (int) config('vth.instructors.max_open_applications');

        if ($open->count() >= $max) {
            throw new RefusedRequest(ApiErrorCode::InstructorApplicationLimitReached, 422, ['max_open_applications' => $max]);
        }

        $application = new InstructorApplication;
        $application->forceFill([
            'applicant_user_id' => $applicant->id,
            'institute_id' => $institute->id,
            'origin' => InstructorApplicationOrigin::SelfService,
            'status' => InstructorApplicationStatus::PendingInstituteApproval,
            'designation' => $values['designation'],
            'applicant_message' => $values['applicant_message'],
            'declaration_accepted_at' => now(),
            'submission_count' => 1,
            'first_submitted_at' => now(),
            'last_submitted_at' => now(),
            'version' => 1,
        ])->save();

        $this->history->handle($application, null, $applicant, ApplicationActorRole::Applicant, 'instructor_application.submitted');

        return $application;
    }
}
