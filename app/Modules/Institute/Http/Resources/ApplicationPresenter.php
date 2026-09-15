<?php

namespace App\Modules\Institute\Http\Resources;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\IdentityAccess\Models\User;
use App\Modules\IdentityAccess\Models\UserIdentity;
use App\Modules\Institute\Enums\ApplicationActorRole;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\DocumentStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Models\InstituteApplicationDocument;
use App\Modules\Institute\Models\InstituteApplicationStatusHistory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Application representations per audience. Internal review notes, actor
 * identities, checksums and removed documents appear only in the reviewer
 * representation; storage paths never appear.
 */
final class ApplicationPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(InstituteApplication $application): array
    {
        return [
            'id' => $application->id,
            'status' => $application->status->value,
            'version' => $application->version,
            'institute_name' => $application->institute_name,
            'institute_name_en' => $application->institute_name_en,
            'eiin' => $application->eiin,
            'institute_type' => $application->institute_type?->value,
            'division' => $application->division,
            'district' => $application->district,
            'submission_count' => $application->submission_count,
            'first_submitted_at' => $application->first_submitted_at?->toIso8601String(),
            'last_submitted_at' => $application->last_submitted_at?->toIso8601String(),
            'decided_at' => $application->decided_at?->toIso8601String(),
            'withdrawn_at' => $application->withdrawn_at?->toIso8601String(),
            'created_at' => $application->created_at->toIso8601String(),
            'updated_at' => $application->updated_at->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forApplicant(InstituteApplication $application): array
    {
        $application->loadMissing(['histories', 'documents', 'institute']);
        $editable = $application->status->isEditableByApplicant();
        $histories = self::orderedHistories($application);

        return [
            ...self::summary($application),
            'fields' => self::fields($application),
            'allowed_actions' => [
                'update' => $editable,
                'submit' => $editable,
                'withdraw' => $application->status->isOpen(),
                'upload_documents' => $editable,
            ],
            'feedback' => self::latestFeedback($histories),
            'history' => $histories->map(fn (InstituteApplicationStatusHistory $history) => self::history($history, internal: false))->all(),
            'documents' => self::activeDocuments($application)->map(fn (InstituteApplicationDocument $document) => self::document($document, reviewer: false, deletable: $editable))->all(),
            'uploads_in_progress' => $application->documents->where('status', DocumentStatus::Uploading)->count(),
            'limits' => self::limits(),
            'institute_id' => $application->institute?->id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function forReviewer(InstituteApplication $application, User $reviewer): array
    {
        $application->loadMissing(['histories.actor', 'documents', 'institute', 'applicant.identities']);
        $histories = self::orderedHistories($application);
        $ownApplication = $application->applicant_user_id === $reviewer->id;
        $gate = Gate::forUser($reviewer);
        $pending = $application->status === ApplicationStatus::PendingGlobalApproval;
        $underReview = in_array($application->status, ApplicationStatus::underReview(), true);
        $applicant = $application->applicant;

        return [
            ...self::summary($application),
            'fields' => self::fields($application),
            'applicant' => [
                'id' => $applicant->id,
                'display_name' => $applicant->display_name,
                'account_status' => $applicant->status->value,
                'identities' => $applicant->identities
                    ->filter(fn (UserIdentity $identity) => $identity->is_primary)
                    ->sortBy(fn (UserIdentity $identity) => $identity->type->value)
                    ->values()
                    ->map(fn (UserIdentity $identity) => [
                        'type' => $identity->type->value,
                        'value' => $identity->identifier,
                        'verified' => $identity->verified_at !== null,
                    ])
                    ->all(),
            ],
            'allowed_actions' => [
                'request_information' => ! $ownApplication && $pending && $gate->allows(PermissionKey::PlatformApplicationsRequestInformation->value),
                'approve' => ! $ownApplication && $pending && $gate->allows(PermissionKey::PlatformApplicationsDecide->value),
                'reject' => ! $ownApplication && $underReview && $gate->allows(PermissionKey::PlatformApplicationsDecide->value),
                'download_documents' => $gate->allows(PermissionKey::PlatformApplicationDocumentsView->value),
            ],
            'own_application' => $ownApplication,
            'conflicts' => self::conflicts($application),
            'history' => $histories->map(fn (InstituteApplicationStatusHistory $history) => self::history($history, internal: true))->all(),
            'documents' => $application->documents
                ->where('status', DocumentStatus::Stored)
                ->sortBy('id')
                ->values()
                ->map(fn (InstituteApplicationDocument $document) => self::document($document, reviewer: true, deletable: false))
                ->all(),
            'uploads_in_progress' => $application->documents->where('status', DocumentStatus::Uploading)->count(),
            'institute_id' => $application->institute?->id,
        ];
    }

    /**
     * The originating application as the Institute Admin sees it: no internal
     * notes and document metadata only.
     *
     * @return array<string, mixed>
     */
    public static function forInstituteAdmin(InstituteApplication $application): array
    {
        $application->loadMissing(['histories', 'documents']);

        return [
            ...self::summary($application),
            'fields' => self::fields($application),
            'history' => self::orderedHistories($application)->map(fn (InstituteApplicationStatusHistory $history) => self::history($history, internal: false))->all(),
            'documents' => self::activeDocuments($application)->map(fn (InstituteApplicationDocument $document) => self::document($document, reviewer: false, deletable: false))->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(InstituteApplication $application): array
    {
        return [
            'institute_name' => $application->institute_name,
            'institute_name_en' => $application->institute_name_en,
            'has_eiin' => $application->has_eiin,
            'eiin' => $application->eiin,
            'eiin_verification' => 'not_verified',
            'institute_type' => $application->institute_type?->value,
            'address_line' => $application->address_line,
            'division' => $application->division,
            'district' => $application->district,
            'upazila' => $application->upazila,
            'union_name' => $application->union_name,
            'contact_phone' => $application->contact_phone,
            'contact_email' => $application->contact_email,
            'head_name' => $application->head_name,
            'head_designation' => $application->head_designation,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function document(InstituteApplicationDocument $document, bool $reviewer, bool $deletable): array
    {
        $data = [
            'id' => $document->id,
            'original_name' => $document->original_name,
            'extension' => $document->extension,
            'mime_type' => $document->mime_type,
            'size_bytes' => $document->size_bytes,
            'scan_status' => $document->scan_status,
            'submitted_at' => $document->submitted_at?->toIso8601String(),
            'created_at' => $document->created_at->toIso8601String(),
        ];

        if ($reviewer) {
            return [...$data, 'sha256' => $document->sha256, 'removed_at' => $document->removed_at?->toIso8601String()];
        }

        return [...$data, 'can_delete' => $deletable && $document->status === DocumentStatus::Stored && $document->removed_at === null];
    }

    /**
     * @return array<string, int>
     */
    public static function limits(): array
    {
        return [
            'max_documents' => (int) config('vth.institutes.documents.max_files'),
            'max_document_bytes' => (int) config('vth.institutes.documents.max_bytes'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function history(InstituteApplicationStatusHistory $history, bool $internal): array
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
     * @param  Collection<int, InstituteApplicationStatusHistory>  $histories
     * @return array<string, mixed>|null
     */
    private static function latestFeedback(Collection $histories): ?array
    {
        $latest = $histories
            ->filter(fn (InstituteApplicationStatusHistory $history) => $history->actor_role === ApplicationActorRole::GlobalAdmin && $history->applicant_visible_note !== null)
            ->last();

        return $latest === null ? null : [
            'status' => $latest->to_status->value,
            'note' => $latest->applicant_visible_note,
            'created_at' => $latest->created_at->toIso8601String(),
        ];
    }

    /**
     * @return array{eiin_registered: bool, other_open_applications: int}
     */
    private static function conflicts(InstituteApplication $application): array
    {
        if ($application->eiin === null) {
            return ['eiin_registered' => false, 'other_open_applications' => 0];
        }

        return [
            'eiin_registered' => Institute::withTrashed()
                ->where('eiin', $application->eiin)
                ->where(fn ($query) => $query->whereNull('source_application_id')->orWhere('source_application_id', '!=', $application->id))
                ->exists(),
            'other_open_applications' => InstituteApplication::query()
                ->where('eiin', $application->eiin)
                ->whereKeyNot($application->id)
                ->whereIn('status', ApplicationStatus::underReview())
                ->count(),
        ];
    }

    /**
     * @return Collection<int, InstituteApplicationStatusHistory>
     */
    private static function orderedHistories(InstituteApplication $application): Collection
    {
        return $application->histories->sortBy('id')->values();
    }

    /**
     * @return Collection<int, InstituteApplicationDocument>
     */
    private static function activeDocuments(InstituteApplication $application): Collection
    {
        return $application->documents
            ->where('status', DocumentStatus::Stored)
            ->whereNull('removed_at')
            ->sortBy('id')
            ->values();
    }
}
