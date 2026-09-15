<?php

namespace App\Modules\Institute\Actions;

use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\AccessScope;
use App\Modules\IdentityAccess\Models\Role;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Enums\MembershipStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Support\ApplicationFields;
use App\Modules\Institute\Support\ApplicationGuard;
use App\Support\Api\ApiErrorCode;
use App\Support\Api\RefusedRequest;
use App\Support\Audit\AuditRecorder;
use App\Support\Database\ConcurrentTransaction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Approves an application atomically: one transaction locks the applicant
 * and the application, re-checks the transition, the applicant's account and
 * EIIN availability, then creates the institute, the active membership and
 * the Institute Admin role, marks the application approved and writes the
 * history and audit records.
 *
 * Unique indexes (institute EIIN, one institute per source application, one
 * membership per user and institute) make a repeated or concurrent approval
 * fail without partial records. The applicant's account status and identity
 * verification are never changed.
 */
final class ApproveApplication
{
    public function __construct(
        private readonly ConcurrentTransaction $transaction,
        private readonly RecordApplicationTransition $history,
        private readonly AuditRecorder $audit,
    ) {}

    public function handle(User $reviewer, string $applicationId, int $version, ?string $applicantNote, ?string $internalNote): Institute
    {
        $applicantId = InstituteApplication::query()->whereKey($applicationId)->where('submission_count', '>', 0)->value('applicant_user_id');

        if ($applicantId === null) {
            ApplicationGuard::lockForReview($applicationId);
        }

        try {
            return $this->transaction->run(function () use ($reviewer, $applicationId, $applicantId, $version, $applicantNote, $internalNote): Institute {
                // Lock order: users → institute_applications → documents → institutes → memberships.
                $applicant = User::query()->whereKey($applicantId)->lockForUpdate()->firstOrFail();
                $application = ApplicationGuard::lockForReview($applicationId);

                ReviewerGuard::refuseSelfReview($application, $reviewer);
                ApplicationGuard::requireStatus($application, $application->status === ApplicationStatus::PendingGlobalApproval);
                ApplicationGuard::requireVersion($application, $version);

                if (! $applicant->status->canAuthenticate()) {
                    throw new RefusedRequest(ApiErrorCode::ApplicationApplicantIneligible, 422, ['account_status' => $applicant->status->value]);
                }

                $errors = ApplicationFields::completenessErrors($application);

                if ($application->documents()->where('status', DocumentStatus::Stored)->whereNull('removed_at')->lockForUpdate()->count() === 0) {
                    $errors['documents'] = [__('institutes.validation.documents_required')];
                }

                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }

                if ($application->eiin !== null && Institute::withTrashed()->where('eiin', $application->eiin)->lockForUpdate()->first(['id']) !== null) {
                    throw new RefusedRequest(ApiErrorCode::EiinUnavailable, 422);
                }

                $institute = $this->createInstitute($application, $reviewer);
                $membership = $this->createMembership($institute, $application, $reviewer);

                $application->forceFill([
                    'status' => ApplicationStatus::Approved,
                    'decided_at' => now(),
                    'decided_by_user_id' => $reviewer->id,
                    'version' => $application->version + 1,
                ])->save();

                $this->history->handle(
                    $application,
                    ApplicationStatus::PendingGlobalApproval,
                    $reviewer,
                    ApplicationActorRole::GlobalAdmin,
                    'institute_application.approved',
                    visibleNote: $applicantNote,
                    internalNote: $internalNote,
                    instituteId: $institute->id,
                );

                $this->audit->record('institute.created', $reviewer, 'institute', $institute->id, ['application_id' => $application->id], $institute->id);
                $this->audit->record('institute_membership.created', $reviewer, 'institute_membership', $membership->id, ['application_id' => $application->id], $institute->id);
                $this->audit->record('institute_membership.role_assigned', $reviewer, 'institute_membership', $membership->id, ['role' => RoleKey::InstituteAdmin->value], $institute->id);

                return $institute;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw str_contains($exception->getMessage(), 'institutes_eiin_unique')
                ? new RefusedRequest(ApiErrorCode::EiinUnavailable, 422)
                : new RefusedRequest(ApiErrorCode::Conflict, 409);
        }
    }

    private function createInstitute(InstituteApplication $application, User $reviewer): Institute
    {
        $institute = new Institute;
        $institute->forceFill([
            'name' => $application->institute_name,
            'name_en' => $application->institute_name_en,
            'eiin' => $application->eiin,
            'type' => $application->institute_type,
            'address_line' => $application->address_line,
            'division' => $application->division,
            'district' => $application->district,
            'upazila' => $application->upazila,
            'union_name' => $application->union_name,
            'contact_phone' => $application->contact_phone,
            'contact_email' => $application->contact_email,
            'head_name' => $application->head_name,
            'head_designation' => $application->head_designation,
            'status' => InstituteStatus::Active,
            'status_changed_at' => now(),
            'source_application_id' => $application->id,
            'approved_at' => now(),
            'approved_by_user_id' => $reviewer->id,
        ])->save();

        return $institute;
    }

    private function createMembership(Institute $institute, InstituteApplication $application, User $reviewer): InstituteMembership
    {
        $membership = new InstituteMembership;
        $membership->forceFill([
            'institute_id' => $institute->id,
            'user_id' => $application->applicant_user_id,
            'status' => MembershipStatus::Active,
            'source' => 'institute_application',
            'source_application_id' => $application->id,
            'created_by_user_id' => $reviewer->id,
            'activated_at' => now(),
        ])->save();

        $role = Role::query()->where('key', RoleKey::InstituteAdmin->value)->where('scope', AccessScope::Institute)->firstOrFail();

        DB::table('institute_membership_roles')->insert([
            'membership_id' => $membership->id,
            'role_id' => $role->id,
            'granted_by_user_id' => $reviewer->id,
            'granted_at' => now(),
        ]);

        return $membership;
    }
}
