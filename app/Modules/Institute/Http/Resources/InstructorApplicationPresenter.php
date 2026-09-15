<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\InstructorApplicationStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\InstructorApplication;
use App\Modules\Institute\Models\InstructorApplicationStatusHistory;
use Illuminate\Support\Collection;

/**
 * Instructor application representations per audience.
 *
 * User-owned identity data (display name, sign-in identifiers, account
 * status) is kept apart from institute-owned professional and application
 * data. Applicant contact details appear in full only in the reviewer
 * detail, masked in reviewer lists, and never to anyone outside the
 * institute; internal notes appear only to reviewers.
 */
final class InstructorApplicationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(InstructorApplication $application): array
    {
        $application->loadMissing('institute');

        return [
            'id' => $application->id,
            'status' => $application->status->value,
            'origin' => $application->origin->value,
            'version' => $application->version,
            'designation' => $application->designation,
            'submission_count' => $application->submission_count,
            'first_submitted_at' => $application->first_submitted_at?->toIso8601String(),
            'last_submitted_at' => $application->last_submitted_at?->toIso8601String(),
            'decided_at' => $application->decided_at?->toIso8601String(),
            'withdrawn_at' => $application->withdrawn_at?->toIso8601String(),
            'created_at' => $application->created_at->toIso8601String(),
            'updated_at' => $application->updated_at->toIso8601String(),
            'institute' => self::institute($application->institute),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function institute(Institute $institute): array
    {
        return [
            ...self::directoryEntry($institute),
            'status' => $institute->status->value,
        ];
    }

    /**
     * Public directory fields: no EIIN, contact details or people.
     *
     * @return array<string, mixed>
     */
    public static function directoryEntry(Institute $institute): array
    {
        return [
            'id' => $institute->id,
            'name' => $institute->name,
            'name_en' => $institute->name_en,
            'type' => $institute->type->value,
            'division' => $institute->division,
            'district' => $institute->district,
            'upazila' => $institute->upazila,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forApplicant(InstructorApplication $application): array
    {
        $application->loadMissing('histories');
        $histories = self::orderedHistories($application);
        // The institute has paused instructor onboarding: the application stays as it is.
        $paused = ! app(InstituteFeatures::class)->isEnabled($application->institute_id, FeatureKey::InstructorOnboarding);

        return [
            ...self::summary($application),
            'applicant_message' => $application->applicant_message,
            'declaration_accepted_at' => $application->declaration_accepted_at?->toIso8601String(),
            'paused' => $paused,
            'allowed_actions' => [
                'resubmit' => ! $paused && $application->status === InstructorApplicationStatus::MoreInformationRequired,
                'withdraw' => $application->status->isOpen(),
            ],
            'feedback' => self::latestFeedback($histories),
            'history' => $histories->map(fn (InstructorApplicationStatusHistory $history) => self::history($history, internal: false))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reviewerSummary(InstructorApplication $application): array
    {
        $application->loadMissing('applicant.identities');

        return [
            ...self::summary($application),
            'applicant' => [
                'id' => $application->applicant->id,
                'display_name' => $application->applicant->display_name,
                'identities' => self::identities($application->applicant, masked: true),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forReviewer(InstructorApplication $application, User $reviewer, CurrentInstitute $context): array
    {
        if (! $context->can(PermissionKey::InstituteInstructorApplicationsDecide)) {
            return self::forDelegatedReviewer($application, $reviewer, $context);
        }

        $application->loadMissing(['histories.actor', 'applicant.identities']);
        $applicant = $application->applicant;
        $own = $application->applicant_user_id === $reviewer->id;
        $pending = $application->status === InstructorApplicationStatus::PendingInstituteApproval;
        $membership = InstituteMembership::query()->where('user_id', $applicant->id)->where('institute_id', $context->institute->id)->with('roles')->first();

        return [
            ...self::summary($application),
            'applicant_message' => $application->applicant_message,
            'declaration_accepted_at' => $application->declaration_accepted_at?->toIso8601String(),
            'applicant' => [
                'id' => $applicant->id,
                'display_name' => $applicant->display_name,
                'account_status' => $applicant->status->value,
                'identities' => self::identities($applicant, masked: false),
            ],
            'existing_membership' => $membership === null ? null : [
                'status' => $membership->status->value,
                'roles' => $membership->roles->pluck('key')->sort()->values()->all(),
            ],
            'allowed_actions' => [
                'request_information' => ! $own && $pending && $context->can(PermissionKey::InstituteInstructorApplicationsRequestInformation),
                'approve' => ! $own && $pending && $context->can(PermissionKey::InstituteInstructorApplicationsDecide),
                'reject' => ! $own && $application->status->isOpen() && $context->can(PermissionKey::InstituteInstructorApplicationsDecide),
            ],
            'own_application' => $own,
            'restricted' => false,
            'history' => self::orderedHistories($application)->map(fn (InstructorApplicationStatusHistory $history) => self::history($history, internal: true))->all(),
        ];
    }

    /**
     * For reviewers without decision authority (delegated Instructors):
     * masked contact details, no account status, roster data, internal notes
     * or reviewer names, and only the actions their permissions allow.
     *
     * @return array<string, mixed>
     */
    private static function forDelegatedReviewer(InstructorApplication $application, User $reviewer, CurrentInstitute $context): array
    {
        $application->loadMissing(['histories', 'applicant.identities']);
        $own = $application->applicant_user_id === $reviewer->id;
        $pending = $application->status === InstructorApplicationStatus::PendingInstituteApproval;

        return [
            ...self::summary($application),
            'applicant_message' => $application->applicant_message,
            'declaration_accepted_at' => $application->declaration_accepted_at?->toIso8601String(),
            'applicant' => [
                'id' => $application->applicant->id,
                'display_name' => $application->applicant->display_name,
                'identities' => self::identities($application->applicant, masked: true),
            ],
            'existing_membership' => null,
            'allowed_actions' => [
                'request_information' => ! $own && $pending && $context->can(PermissionKey::InstituteInstructorApplicationsRequestInformation),
                'approve' => false,
                'reject' => false,
            ],
            'own_application' => $own,
            'restricted' => true,
            'history' => self::orderedHistories($application)->map(fn (InstructorApplicationStatusHistory $history) => self::history($history, internal: false))->all(),
        ];
    }

    /**
     * The instructor's own panel: the institute, their own account (masked
     * identifiers), their membership and the approval that granted the role.
     *
     * @return array<string, mixed>
     */
    public static function workspace(CurrentInstitute $context, User $user, ?InstructorApplication $approval): array
    {
        $approval?->loadMissing('histories');
        $membership = $context->membership;

        return [
            'institute' => self::institute($context->institute),
            'membership' => [
                'id' => $membership->id,
                'status' => $membership->status->value,
                'roles' => $membership->roles->pluck('key')->sort()->values()->all(),
                'activated_at' => $membership->activated_at?->toIso8601String(),
                'permissions' => array_map(fn (PermissionKey $permission) => $permission->value, $context->permissions),
            ],
            'profile' => [
                'display_name' => $user->display_name,
                'account_status' => $user->status->value,
                'identities' => self::identities($user, masked: true),
            ],
            'professional' => [
                'designation' => $approval?->designation,
            ],
            'approval' => $approval === null ? null : [
                'application_id' => $approval->id,
                'origin' => $approval->origin->value,
                'status' => $approval->status->value,
                'decided_at' => $approval->decided_at?->toIso8601String(),
                'history' => self::orderedHistories($approval)->map(fn (InstructorApplicationStatusHistory $history) => self::history($history, internal: false))->all(),
            ],
        ];
    }

    /**
     * @return list<array{type: string, value: string, verified: bool}>
     */
    private static function identities(User $user, bool $masked): array
    {
        return $user->loadMissing('identities')->identities
            ->filter(fn (UserIdentity $identity) => $identity->is_primary)
            ->sortBy(fn (UserIdentity $identity) => $identity->type->value)
            ->values()
            ->map(fn (UserIdentity $identity) => [
                'type' => $identity->type->value,
                'value' => $masked ? $identity->normalized()->masked() : $identity->identifier,
                'verified' => $identity->verified_at !== null,
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function history(InstructorApplicationStatusHistory $history, bool $internal): array
    {
        $data = [
            'id' => $history->id,
            'from_status' => $history->from_status?->value,
            'to_status' => $history->to_status->value,
            'actor_role' => $history->actor_role->value,
            'note' => $history->applicant_visible_note,
            'created_at' => $history->created_at->toIso8601String(),
        ];

        if (! $internal) {
            return $data;
        }

        return [
            ...$data,
            'internal_note' => $history->internal_note,
            'actor' => ['id' => $history->actor->id, 'display_name' => $history->actor->display_name],
        ];
    }

    /**
     * @param  Collection<int, InstructorApplicationStatusHistory>  $histories
     * @return array<string, mixed>|null
     */
    private static function latestFeedback(Collection $histories): ?array
    {
        $latest = $histories
            ->filter(fn (InstructorApplicationStatusHistory $history) => $history->actor_role === ApplicationActorRole::InstituteAdmin && $history->applicant_visible_note !== null)
            ->last();

        return $latest === null ? null : [
            'status' => $latest->to_status->value,
            'note' => $latest->applicant_visible_note,
            'created_at' => $latest->created_at->toIso8601String(),
        ];
    }

    /**
     * @return Collection<int, InstructorApplicationStatusHistory>
     */
    private static function orderedHistories(InstructorApplication $application): Collection
    {
        return $application->histories->sortBy('id')->values();
    }
}
