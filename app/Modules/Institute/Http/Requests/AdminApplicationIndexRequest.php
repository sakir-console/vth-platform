<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Enums\ApplicationStatus;
use App\Modules\Institute\Enums\InstituteType;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Support\BangladeshLocations;
use App\Modules\Institute\Support\EiinNormalizer;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Review queue filters. Applications that were never submitted are never
 * listed.
 */
final class AdminApplicationIndexRequest extends ListRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformApplicationsView->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $statuses = array_map(fn (ApplicationStatus $status) => $status->value, array_filter(ApplicationStatus::cases(), fn (ApplicationStatus $status) => $status !== ApplicationStatus::Draft));

        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', 'string', Rule::in(['under_review', ...$statuses])],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'institute_type' => ['sometimes', 'nullable', 'string', Rule::enum(InstituteType::class)],
            'division' => ['sometimes', 'nullable', 'string', Rule::in(BangladeshLocations::divisions())],
            'district' => ['sometimes', 'nullable', 'string', Rule::in(BangladeshLocations::districts())],
            'submitted_from' => ['sometimes', 'nullable', 'date'],
            'submitted_to' => ['sometimes', 'nullable', 'date', 'after_or_equal:submitted_from'],
            'sort' => ['sometimes', 'nullable', 'string', Rule::in(['submitted', '-submitted'])],
        ];
    }

    /**
     * @return Builder<InstituteApplication>
     */
    public function filteredQuery(): Builder
    {
        $filters = $this->validated();
        $query = InstituteApplication::query()->with('applicant')->where('submission_count', '>', 0);
        $status = $filters['status'] ?? 'under_review';

        $status === 'under_review'
            ? $query->whereIn('status', ApplicationStatus::underReview())
            : $query->where('status', $status);

        foreach (['institute_type', 'division', 'district'] as $field) {
            if (($filters[$field] ?? null) !== null) {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['q'] ?? null) !== null) {
            $term = (string) $filters['q'];
            $eiin = (new EiinNormalizer)->normalize($term);

            $query->where(fn (Builder $search) => $search
                ->where('institute_name', 'like', $this->likeTerm($term))
                ->orWhere('institute_name_en', 'like', $this->likeTerm($term))
                ->when($eiin !== null, fn (Builder $byEiin) => $byEiin->orWhere('eiin', $eiin)));
        }

        if (($filters['submitted_from'] ?? null) !== null) {
            $query->where('last_submitted_at', '>=', $this->date('submitted_from')?->startOfDay());
        }

        if (($filters['submitted_to'] ?? null) !== null) {
            $query->where('last_submitted_at', '<=', $this->date('submitted_to')?->endOfDay());
        }

        $direction = ($filters['sort'] ?? 'submitted') === '-submitted' ? 'desc' : 'asc';

        return $query->orderBy('last_submitted_at', $direction)->orderBy('id', $direction);
    }
}
