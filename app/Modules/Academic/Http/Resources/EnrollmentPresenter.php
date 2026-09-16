<?php

namespace App\Modules\Academic\Http\Resources;

use App\Modules\Academic\Enums\AcademicSessionStatus;
use App\Modules\Academic\Enums\EnrollmentStatus;
use App\Modules\Academic\Models\StudentEnrollment;
use App\Modules\Academic\Models\StudentEnrollmentEvent;
use App\Modules\IdentityAccess\Enums\IdentityType;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Models\InstituteMembership;

/**
 * Enrollments for Institute Admins: the student's name and username, roll
 * number, status, dates and history. No contact details, guardians or other
 * institutes' records.
 */
final class EnrollmentPresenter
{
    public const MAX_EVENTS = 50;

    /**
     * @return array<string, mixed>
     */
    public static function row(StudentEnrollment $enrollment, bool $manage): array
    {
        $live = $enrollment->status->isLive();

        return [
            'id' => $enrollment->id,
            'status' => $enrollment->status->value,
            'roll_number' => $enrollment->roll_number,
            'version' => $enrollment->version,
            'enrolled_on' => $enrollment->enrolled_on->toDateString(),
            'activated_at' => $enrollment->activated_at?->toIso8601String(),
            'ended_at' => $enrollment->ended_at?->toIso8601String(),
            'student' => self::student($enrollment->student),
            'allowed_actions' => [
                'change_roll' => $manage && $live,
                'move' => $manage && $live,
                'end' => $manage && $enrollment->status === EnrollmentStatus::Active,
                'cancel' => $manage && $enrollment->status === EnrollmentStatus::Planned,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function detail(StudentEnrollment $enrollment, bool $canManage): array
    {
        $enrollment->loadMissing(['student.identities', 'section', 'sessionClass.level', 'session']);
        $manage = $canManage && $enrollment->session->status !== AcademicSessionStatus::Closed;
        $events = $enrollment->events()->with('actor')->orderByDesc('occurred_at')->orderByDesc('id');

        return [
            ...self::row($enrollment, $manage),
            'end_reason' => $enrollment->end_reason,
            'previous_enrollment_id' => $enrollment->previous_enrollment_id,
            'next_enrollment_id' => StudentEnrollment::query()->where('previous_enrollment_id', $enrollment->id)->value('id'),
            'section' => ['id' => $enrollment->section->id, 'name' => $enrollment->section->name],
            'class' => ['id' => $enrollment->sessionClass->id, 'level' => AcademicPresenter::level($enrollment->sessionClass->level)],
            'session' => AcademicPresenter::sessionSummary($enrollment->session),
            'events' => $events->limit(self::MAX_EVENTS)->get()->map(fn (StudentEnrollmentEvent $event) => self::event($event))->all(),
            'events_total' => $enrollment->events()->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function event(StudentEnrollmentEvent $event): array
    {
        return [
            'id' => $event->id,
            'event' => $event->event->value,
            'from_status' => $event->from_status,
            'to_status' => $event->to_status,
            'from_roll_number' => $event->from_roll_number,
            'to_roll_number' => $event->to_roll_number,
            'related_enrollment_id' => $event->related_enrollment_id,
            'actor' => ['display_name' => $event->actor->display_name],
            'occurred_at' => $event->occurred_at->toIso8601String(),
        ];
    }

    /**
     * An unenrolled student; `current_enrollment` says whether the student is
     * currently enrolled in this institute or elsewhere, without naming it.
     *
     * @param  array<string, string>  $currentInstitutes  student user id => institute id of the active enrollment
     * @return array<string, mixed>
     */
    public static function unenrolled(InstituteMembership $membership, array $currentInstitutes): array
    {
        $current = $currentInstitutes[$membership->user_id] ?? null;

        return [
            'membership_id' => $membership->id,
            'student' => self::student($membership->user),
            'current_enrollment' => $current === null ? null : ($current === $membership->institute_id ? 'this_institute' : 'elsewhere'),
        ];
    }

    /**
     * @return array{id: string, display_name: string|null, username: string|null}
     */
    private static function student(User $student): array
    {
        $username = $student->identities->first(fn (UserIdentity $identity) => $identity->type === IdentityType::Username);

        return ['id' => $student->id, 'display_name' => $student->display_name, 'username' => $username?->identifier];
    }
}
