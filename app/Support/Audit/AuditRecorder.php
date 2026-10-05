<?php

namespace App\Support\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * Writes audit records. Properties are restricted to an allow-list of
 * identifiers, statuses and technical metadata: passwords, credentials,
 * document contents, original filenames, notes, reasons and contact details
 * can never be stored (reasons and notes live in their own history tables).
 */
final class AuditRecorder
{
    /** @var list<string> */
    public const ALLOWED_PROPERTIES = [
        'academic_level_id',
        'academic_session_id',
        'application_id',
        'assignment_id',
        'class_section_id',
        'class_subject_id',
        'enrollment_id',
        'previous_enrollment_id',
        'session_class_id',
        'subject_id',
        // Phase 3: curriculum, content and media identifiers only (never titles,
        // text, labels, messages, reasons or filenames). chapter_id and variant
        // are reserved for Phase 4 events.
        'block_count',
        'chapter_id',
        'concept_id',
        'content_id',
        'content_version_id',
        'curriculum_id',
        'curriculum_version_id',
        'kind',
        'locales',
        'media_id',
        // Phase 4 (D-174): counts of a saved version's check questions and slides.
        'question_count',
        'slide_count',
        'reason_code',
        'topic_id',
        'variant',
        // Phase 5 (D-217): identifiers and counts of staff access to child-level
        // data and of assessment lifecycle events; never names, titles, answers,
        // letters, numbers, scores, states or misconception ids per child.
        'assessment_id',
        'delivery',
        'enrollment_ids',
        'from_version',
        'item_count',
        'mark_count',
        'misconception_count',
        'sheet_status',
        'student_count',
        'to_version',
        // Owner decision O-12: a learner-history erasure records counts only
        // (rows per table, mastery rows recomputed or removed), its outcome and
        // whether the learning profile went; never dates, answers or states.
        'erased_counts',
        'erasure_outcome',
        'mastery_counts',
        'profile_removed',
        'document_id',
        'environment',
        'feature',
        'fields',
        'from_status',
        'grant_id',
        'guardian_link_id',
        'history_id',
        'identity_types',
        'institute_id',
        'instructor_application_id',
        'is_primary',
        'membership_id',
        'mime_type',
        'origin',
        'permission',
        'removal',
        'role',
        'sha256',
        'size_bytes',
        'student_application_id',
        'student_user_id',
        'submission_count',
        'to_status',
        'version',
    ];

    public function __construct(private readonly Request $request) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function record(
        string $event,
        ?Authenticatable $actor,
        string $subjectType,
        ?string $subjectId,
        array $properties = [],
        ?string $instituteId = null,
        ?string $actorType = null,
    ): AuditLog {
        $unexpected = array_diff(array_keys($properties), self::ALLOWED_PROPERTIES);

        if ($unexpected !== []) {
            throw new InvalidArgumentException('Audit properties are not allowed: '.implode(', ', $unexpected));
        }

        $actorType ??= $actor !== null ? 'user' : 'system';
        $fromRequest = $actorType === 'user' && $this->request->route() !== null;

        $log = new AuditLog;
        $log->forceFill([
            'occurred_at' => now(),
            'actor_type' => $actorType,
            'actor_user_id' => $actor?->getAuthIdentifier(),
            'event' => $event,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'institute_id' => $instituteId,
            'properties' => $properties === [] ? null : $properties,
            'ip_address' => $fromRequest ? $this->request->ip() : null,
            'user_agent' => $fromRequest ? mb_substr((string) $this->request->userAgent(), 0, 255) ?: null : null,
        ])->save();

        return $log;
    }
}
