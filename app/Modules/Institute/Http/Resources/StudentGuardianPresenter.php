<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Access\RoleKey;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Access\CurrentGuardianChild;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Access\InstituteFeatures;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\GuardianLinkOrigin;
use App\Modules\Institute\Enums\GuardianLinkStatus;
use App\Modules\Institute\Enums\StudentApplicationStatus;
use App\Modules\Institute\Models\GuardianStudentLink;
use App\Modules\Institute\Models\InstituteMembership;
use App\Modules\Institute\Models\StudentApplication;
use App\Modules\Institute\Models\StudentApplicationStatusHistory;
use App\Modules\Institute\Support\StudentGuardianGuard;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Student application, guardian link, child and student workspace
 * representations per audience.
 *
 * - A guardian sees a child's data only through a verified link; invitations
 *   show only the institute and the relationship.
 * - Guardian contact details appear in full only in a reviewer's application
 *   detail; lists mask them.
 * - Internal notes appear only to Institute Admins.
 */
final class StudentGuardianPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function applicationSummary(StudentApplication $application): array
    {
        $application->loadMissing('institute');

        return [
            'id' => $application->id,
            'status' => $application->status->value,
            'version' => $application->version,
            'student_display_name' => $application->student_display_name,
            'relationship' => $application->relationship->value,
            'submission_count' => $application->submission_count,
            'first_submitted_at' => $application->first_submitted_at?->toIso8601String(),
            'last_submitted_at' => $application->last_submitted_at?->toIso8601String(),
            'decided_at' => $application->decided_at?->toIso8601String(),
            'withdrawn_at' => $application->withdrawn_at?->toIso8601String(),
            'created_at' => $application->created_at->toIso8601String(),
            'updated_at' => $application->updated_at->toIso8601String(),
            'institute' => InstructorApplicationPresenter::institute($application->institute),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forApplicant(StudentApplication $application, User $guardian): array
    {
        $application->loadMissing(['histories', 'link', 'student.identities']);
        $link = $application->link;
        $verified = $link !== null && $link->status === GuardianLinkStatus::Verified && $link->guardian_user_id === $guardian->id;
        $student = $verified && $application->student !== null ? [
            'id' => $application->student->id,
            'display_name' => $application->student->display_name,
            'username' => self::username($application->student),
            'credentials_state' => StudentGuardianGuard::credentialsState($application->student),
        ] : null;
        $histories = $application->histories->sortBy('id')->values();
        // The institute has paused student onboarding: the application stays as it is.
        $paused = ! app(InstituteFeatures::class)->isEnabled($application->institute_id, FeatureKey::StudentOnboarding);

        return [
            ...self::applicationSummary($application),
            'applicant_message' => $application->applicant_message,
            'declaration_accepted_at' => $application->declaration_accepted_at?->toIso8601String(),
            'paused' => $paused,
            'allowed_actions' => [
                'resubmit' => ! $paused && $application->status === StudentApplicationStatus::MoreInformationRequired,
                'withdraw' => $application->status->isOpen(),
                'set_student_password' => $student !== null && $student['credentials_state'] === 'not_set',
            ],
            'student' => $student,
            'guardian_link' => $link === null || $link->guardian_user_id !== $guardian->id ? null : ['id' => $link->id, 'status' => $link->status->value],
            'feedback' => self::latestFeedback($histories),
            'history' => $histories->map(fn (StudentApplicationStatusHistory $history) => self::history($history, internal: false))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function reviewerSummary(StudentApplication $application): array
    {
        $application->loadMissing('applicant.identities');

        return [
            ...self::applicationSummary($application),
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
    public static function forReviewer(StudentApplication $application, User $reviewer, CurrentInstitute $context): array
    {
        $application->loadMissing(['histories.actor', 'applicant.identities', 'student.identities']);
        $own = $application->applicant_user_id === $reviewer->id;
        $pending = $application->status === StudentApplicationStatus::PendingInstituteApproval;

        return [
            ...self::applicationSummary($application),
            'applicant_message' => $application->applicant_message,
            'declaration_accepted_at' => $application->declaration_accepted_at?->toIso8601String(),
            'applicant' => [
                'id' => $application->applicant->id,
                'display_name' => $application->applicant->display_name,
                'account_status' => $application->applicant->status->value,
                'identities' => self::identities($application->applicant, masked: false),
            ],
            'student' => $application->student === null ? null : [
                'id' => $application->student->id,
                'display_name' => $application->student->display_name,
                'username' => self::username($application->student),
                'credentials_state' => StudentGuardianGuard::credentialsState($application->student),
            ],
            'possible_duplicates' => self::duplicates($application),
            'allowed_actions' => [
                'request_information' => ! $own && $pending && $context->can(PermissionKey::InstituteStudentApplicationsRequestInformation),
                'approve' => ! $own && $pending && $context->can(PermissionKey::InstituteStudentApplicationsDecide),
                'reject' => ! $own && $application->status->isOpen() && $context->can(PermissionKey::InstituteStudentApplicationsDecide),
            ],
            'own_application' => $own,
            'history' => $application->histories->sortBy('id')->values()->map(fn (StudentApplicationStatusHistory $history) => self::history($history, internal: true))->all(),
        ];
    }

    /**
     * Names are not identities: these are warnings for the reviewer, never refusals.
     *
     * @return array{same_name_applications: list<array<string, mixed>>, same_name_students: int}
     */
    public static function duplicates(StudentApplication $application): array
    {
        return [
            'same_name_applications' => StudentApplication::query()
                ->where('institute_id', $application->institute_id)
                ->where('student_name_key', $application->student_name_key)
                ->whereKeyNot($application->id)
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(['id', 'status', 'applicant_user_id', 'created_at'])
                ->map(fn (StudentApplication $other) => [
                    'id' => $other->id,
                    'status' => $other->status->value,
                    'same_guardian' => $other->applicant_user_id === $application->applicant_user_id,
                    'created_at' => $other->created_at->toIso8601String(),
                ])
                ->all(),
            'same_name_students' => InstituteMembership::query()
                ->where('institute_id', $application->institute_id)
                ->whereHas('roles', fn ($role) => $role->where('key', RoleKey::Student->value))
                ->whereHas('user', fn ($user) => $user->where('display_name', $application->student_display_name))
                ->when($application->student_user_id !== null, fn ($query) => $query->where('user_id', '!=', $application->student_user_id))
                ->count(),
        ];
    }

    /**
     * A guardian's own link. Before an invitation is accepted only the
     * institute and the relationship are shown; child data appears only once
     * the link is verified.
     *
     * @return array<string, mixed>
     */
    public static function linkForGuardian(GuardianStudentLink $link): array
    {
        $link->loadMissing(['institute', 'student']);
        $verified = $link->status === GuardianLinkStatus::Verified;

        $data = [
            'id' => $link->id,
            'status' => $link->status->value,
            'origin' => $link->origin->value,
            'relationship' => $link->relationship->value,
            'version' => $link->version,
            'created_at' => $link->created_at->toIso8601String(),
            'institute' => ['id' => $link->institute->id, 'name' => $link->institute->name, 'name_en' => $link->institute->name_en],
            // Paused guardian-link management: requests wait, invitations cannot be accepted yet.
            'paused' => $paused = ! app(InstituteFeatures::class)->isEnabled($link->institute_id, FeatureKey::GuardianLinks),
            'allowed_actions' => [
                'withdraw' => $link->status === GuardianLinkStatus::PendingVerification && $link->origin === GuardianLinkOrigin::GuardianRequest,
                'accept' => ! $paused && $link->status === GuardianLinkStatus::PendingGuardianAcceptance,
                'decline' => $link->status === GuardianLinkStatus::PendingGuardianAcceptance,
                'revoke' => $verified,
            ],
        ];

        if ($link->status === GuardianLinkStatus::PendingGuardianAcceptance) {
            return $data;
        }

        return [
            ...$data,
            'requested_student_username' => $link->origin === GuardianLinkOrigin::GuardianRequest ? $link->requested_student_username : null,
            'is_primary' => $verified && $link->is_primary,
            'verified_at' => $link->verified_at?->toIso8601String(),
            'decided_at' => $link->decided_at?->toIso8601String(),
            'revoked_at' => $link->revoked_at?->toIso8601String(),
            'visible_reason' => $link->visible_reason,
            'student' => $verified && $link->student !== null ? ['id' => $link->student->id, 'display_name' => $link->student->display_name] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function linkForInstitute(GuardianStudentLink $link, User $reviewer, CurrentInstitute $context): array
    {
        $link->loadMissing(['guardian.identities', 'student.identities']);
        $own = $link->guardian_user_id === $reviewer->id;
        $decide = ! $own && $context->can(PermissionKey::InstituteGuardianLinksDecide);
        $student = $link->student ?? self::requestedStudent($link);

        return [
            'id' => $link->id,
            'status' => $link->status->value,
            'origin' => $link->origin->value,
            'relationship' => $link->relationship->value,
            'is_primary' => $link->status === GuardianLinkStatus::Verified && $link->is_primary,
            'version' => $link->version,
            'requested_student_username' => $link->requested_student_username,
            'guardian' => [
                'id' => $link->guardian->id,
                'display_name' => $link->guardian->display_name,
                'account_status' => $link->guardian->status->value,
                'identities' => self::identities($link->guardian, masked: true),
            ],
            'student' => $student === null ? null : [
                'id' => $student->id,
                'display_name' => $student->display_name,
                'username' => self::username($student),
            ],
            'created_at' => $link->created_at->toIso8601String(),
            'verified_at' => $link->verified_at?->toIso8601String(),
            'guardian_accepted_at' => $link->guardian_accepted_at?->toIso8601String(),
            'decided_at' => $link->decided_at?->toIso8601String(),
            'revoked_at' => $link->revoked_at?->toIso8601String(),
            'visible_reason' => $link->visible_reason,
            'internal_note' => $link->internal_note,
            'own_link' => $own,
            'allowed_actions' => [
                'verify' => $decide && $link->status === GuardianLinkStatus::PendingVerification,
                'reject' => $decide && $link->status === GuardianLinkStatus::PendingVerification,
                'revoke' => $decide && in_array($link->status, [GuardianLinkStatus::Verified, GuardianLinkStatus::PendingGuardianAcceptance], true),
                'make_primary' => $decide && $link->status === GuardianLinkStatus::Verified && ! $link->is_primary,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function child(CurrentGuardianChild $child): array
    {
        $verified = GuardianStudentLink::query()->where('student_user_id', $child->student->id)->where('status', GuardianLinkStatus::Verified)->count();

        return [
            'student' => [
                'id' => $child->student->id,
                'display_name' => $child->student->display_name,
                'username' => self::username($child->student),
                'account_status' => $child->student->status->value,
                'credentials_state' => StudentGuardianGuard::credentialsState($child->student),
            ],
            'institute' => InstructorApplicationPresenter::institute($child->link->institute),
            'membership' => [
                'status' => $child->membership->status->value,
                'activated_at' => $child->membership->activated_at?->toIso8601String(),
            ],
            'link' => [
                'id' => $child->link->id,
                'relationship' => $child->link->relationship->value,
                'is_primary' => $child->link->is_primary,
                'verified_at' => $child->link->verified_at?->toIso8601String(),
                'version' => $child->link->version,
            ],
            'verified_guardians' => $verified,
            'is_last_verified_guardian' => $verified === 1,
        ];
    }

    /**
     * The signed-in person's guardian dashboard: verified children, invitations,
     * link requests and applications. Reachable with zero verified children.
     *
     * @return array<string, mixed>
     */
    public static function overview(User $user): array
    {
        $links = GuardianStudentLink::query()->where('guardian_user_id', $user->id)->with(['institute', 'student'])->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get();

        return [
            'is_guardian' => Gate::forUser($user)->allows(PermissionKey::GuardianWorkspaceView->value),
            'children' => $links->where('status', GuardianLinkStatus::Verified)->values()->map(fn (GuardianStudentLink $link) => [
                'link_id' => $link->id,
                'student' => ['id' => $link->student->id, 'display_name' => $link->student->display_name],
                'institute' => ['id' => $link->institute->id, 'name' => $link->institute->name, 'name_en' => $link->institute->name_en],
                'relationship' => $link->relationship->value,
                'is_primary' => $link->is_primary,
                'usable' => StudentGuardianGuard::usableStudentMembership($link->student, $link->institute_id) !== null,
            ])->all(),
            'invitations' => $links->where('status', GuardianLinkStatus::PendingGuardianAcceptance)->values()->map(fn (GuardianStudentLink $link) => self::linkForGuardian($link))->all(),
            'link_requests' => $links->where('origin', GuardianLinkOrigin::GuardianRequest)->where('status', '!=', GuardianLinkStatus::Verified)->values()->map(fn (GuardianStudentLink $link) => self::linkForGuardian($link))->all(),
            'applications' => StudentApplication::query()->where('applicant_user_id', $user->id)->with('institute')->orderByDesc('created_at')->orderByDesc('id')->limit(50)->get()
                ->map(fn (StudentApplication $application) => self::applicationSummary($application))->all(),
            'limits' => [
                'max_open_student_applications' => (int) config('vth.guardians.max_open_student_applications'),
                'max_open_link_requests' => (int) config('vth.guardians.max_open_link_requests'),
                'max_verified_guardians' => (int) config('vth.guardians.max_verified_guardians_per_student'),
            ],
        ];
    }

    /**
     * The student's own panel; guardians are listed by name and relationship only.
     *
     * @return array<string, mixed>
     */
    public static function studentWorkspace(CurrentInstitute $context, User $student): array
    {
        $membership = $context->membership;

        return [
            'institute' => InstructorApplicationPresenter::institute($context->institute),
            'profile' => [
                'display_name' => $student->display_name,
                'username' => self::username($student),
                'account_status' => $student->status->value,
            ],
            'membership' => [
                'id' => $membership->id,
                'status' => $membership->status->value,
                'roles' => $membership->roles->pluck('key')->sort()->values()->all(),
                'activated_at' => $membership->activated_at?->toIso8601String(),
                'permissions' => array_map(fn (PermissionKey $permission) => $permission->value, $context->permissions),
            ],
            'guardians' => GuardianStudentLink::query()
                ->where('student_user_id', $student->id)
                ->where('institute_id', $context->institute->id)
                ->where('status', GuardianLinkStatus::Verified)
                ->with('guardian')
                ->orderByDesc('is_primary')
                ->orderBy('verified_at')
                ->get()
                ->map(fn (GuardianStudentLink $link) => [
                    'display_name' => $link->guardian->display_name,
                    'relationship' => $link->relationship->value,
                    'is_primary' => $link->is_primary,
                ])
                ->all(),
        ];
    }

    /**
     * A student member's verified guardians at that membership's institute,
     * for the Institute Admin members list: name, relationship, primary flag
     * and masked mobile number only — never notes, reasons or other links.
     *
     * @return array{student: array{id: string, display_name: string|null}, guardians: list<array<string, mixed>>}
     */
    public static function verifiedGuardians(InstituteMembership $membership): array
    {
        $membership->loadMissing('user');

        return [
            'student' => ['id' => $membership->user->id, 'display_name' => $membership->user->display_name],
            'guardians' => GuardianStudentLink::query()
                ->where('institute_id', $membership->institute_id)
                ->where('student_user_id', $membership->user_id)
                ->where('status', GuardianLinkStatus::Verified)
                ->with('guardian.identities')
                ->orderByDesc('is_primary')
                ->orderBy('verified_at')
                ->orderBy('id')
                ->get()
                ->map(fn (GuardianStudentLink $link) => [
                    'link_id' => $link->id,
                    'display_name' => $link->guardian->display_name,
                    'relationship' => $link->relationship->value,
                    'is_primary' => $link->is_primary,
                    'verified_at' => $link->verified_at?->toIso8601String(),
                    'phone' => self::maskedPhone($link->guardian),
                ])
                ->values()
                ->all(),
        ];
    }

    private static function maskedPhone(User $user): ?string
    {
        $phones = $user->loadMissing('identities')->identities->filter(fn (UserIdentity $identity) => $identity->type === IdentityType::Phone);

        return ($phones->firstWhere('is_primary', true) ?? $phones->first())?->normalized()->masked();
    }

    private static function requestedStudent(GuardianStudentLink $link): ?User
    {
        if ($link->requested_student_username === null) {
            return null;
        }

        $identity = UserIdentity::query()->where('type', IdentityType::Username)->where('identifier', $link->requested_student_username)->with('user')->first();

        return $identity !== null && StudentGuardianGuard::usableStudentMembership($identity->user, $link->institute_id) !== null ? $identity->user : null;
    }

    private static function username(User $user): ?string
    {
        return $user->loadMissing('identities')->identities->first(fn (UserIdentity $identity) => $identity->type === IdentityType::Username)?->identifier;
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
    private static function history(StudentApplicationStatusHistory $history, bool $internal): array
    {
        $data = [
            'id' => $history->id,
            'from_status' => $history->from_status?->value,
            'to_status' => $history->to_status->value,
            'actor_role' => $history->actor_role->value,
            'note' => $history->applicant_visible_note,
            'created_at' => $history->created_at->toIso8601String(),
        ];

        return $internal ? [
            ...$data,
            'internal_note' => $history->internal_note,
            'actor' => ['id' => $history->actor->id, 'display_name' => $history->actor->display_name],
        ] : $data;
    }

    /**
     * @param  Collection<int, StudentApplicationStatusHistory>  $histories
     * @return array<string, mixed>|null
     */
    private static function latestFeedback(Collection $histories): ?array
    {
        $latest = $histories->filter(fn (StudentApplicationStatusHistory $history) => $history->actor_role === ApplicationActorRole::InstituteAdmin && $history->applicant_visible_note !== null)->last();

        return $latest === null ? null : [
            'status' => $latest->to_status->value,
            'note' => $latest->applicant_visible_note,
            'created_at' => $latest->created_at->toIso8601String(),
        ];
    }
}
