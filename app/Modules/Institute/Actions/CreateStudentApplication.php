<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Actions\AssignAccountRole;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Support\InstructorApplicationGuard;
use App\Modules\Institute\Support\StudentGuardianGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * A signed-in account applies to enrol a child at an institute and becomes a
 * guardian (other roles are kept). Children may share a name, so names are
 * never refused as duplicates; reviewers see warnings instead.
 *
 * The client's submission key makes an accidental repeat submission return
 * the application already created with that key. The guardian's row is
 * locked so the open-application limit holds under concurrent requests.
 */
final class CreateStudentApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordStudentApplicationTransition $history,
        private readonly AssignAccountRole $roles,
        private readonly InstituteFeatures $features,
    ) {}

    /**
     * @param  array{student_display_name: string, relationship: string, applicant_message: ?string}  $values
     * @return array{0: StudentApplication, 1: bool} the application and whether this request created it
     */
    public function handle(User $guardian, string $instituteId, array $values, string $submissionKey): array
    {
        $existing = $this->replay($guardian, $submissionKey);

        if ($existing !== null) {
            return [$existing, false];
        }

        try {
            return [$this->transaction->run(fn () => $this->create($guardian, $instituteId, $values, $submissionKey)), true];
        } catch (UniqueConstraintViolationException) {
            // The same submission key committed first in a concurrent request.
            return [$this->replay($guardian, $submissionKey) ?? throw new RefusedRequest(ApiErrorCode::Conflict, 409), false];
        }
    }

    /**
     * @param  array{student_display_name: string, relationship: string, applicant_message: ?string}  $values
     */
    private function create(User $guardian, string $instituteId, array $values, string $submissionKey): StudentApplication
    {
        $locked = StudentGuardianGuard::lockUsers($guardian->id)->firstOrFail();
        StudentGuardianGuard::refuseStudentAccount($locked);

        $institute = InstructorApplicationGuard::lockInstitute($instituteId);

        if ($institute === null || ! InstructorApplicationGuard::isEligible($institute)) {
            throw ValidationException::withMessages(['requested_institute_id' => [__('guardians.validation.institute_unavailable')]]);
        }

        $this->features->require($institute->id, FeatureKey::StudentOnboarding);

        $max = (int) config('vth.guardians.max_open_student_applications');
        $open = StudentApplication::query()->where('applicant_user_id', $guardian->id)->whereIn('status', StudentApplicationStatus::open())->count();

        if ($open >= $max) {
            throw new RefusedRequest(ApiErrorCode::StudentApplicationLimitReached, 422, ['max_open_student_applications' => $max]);
        }

        $application = new StudentApplication;
        $application->forceFill([
            'applicant_user_id' => $guardian->id,
            'institute_id' => $institute->id,
            'status' => StudentApplicationStatus::PendingInstituteApproval,
            'student_display_name' => $values['student_display_name'],
            'student_name_key' => StudentApplication::nameKey($values['student_display_name']),
            'relationship' => $values['relationship'],
            'applicant_message' => $values['applicant_message'],
            'submission_key' => $submissionKey,
            'declaration_accepted_at' => now(),
            'submission_count' => 1,
            'first_submitted_at' => now(),
            'last_submitted_at' => now(),
            'version' => 1,
        ])->save();

        $this->history->handle($application, null, $locked, ApplicationActorRole::Applicant, 'student_application.submitted');
        $this->roles->handle($locked, RoleKey::Guardian, null);

        return $application;
    }

    private function replay(User $guardian, string $submissionKey): ?StudentApplication
    {
        return StudentApplication::query()->where('applicant_user_id', $guardian->id)->where('submission_key', $submissionKey)->first();
    }
}
