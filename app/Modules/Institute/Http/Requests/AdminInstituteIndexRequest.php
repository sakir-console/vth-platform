<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Support\BangladeshLocations;
use App\Modules\Institute\Support\EiinNormalizer;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AdminInstituteIndexRequest extends ListRequest
{
    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformInstitutesView->value);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', 'nullable', 'string', Rule::enum(InstituteStatus::class)],
            'q' => ['sometimes', 'nullable', 'string', 'max:200'],
            'division' => ['sometimes', 'nullable', 'string', Rule::in(BangladeshLocations::divisions())],
            'district' => ['sometimes', 'nullable', 'string', Rule::in(BangladeshLocations::districts())],
        ];
    }

    /**
     * @return Builder<Institute>
     */
    public function filteredQuery(): Builder
    {
        $filters = $this->validated();
        $query = Institute::query();

        foreach (['status', 'division', 'district'] as $field) {
            if (($filters[$field] ?? null) !== null) {
                $query->where($field, $filters[$field]);
            }
        }

        if (($filters['q'] ?? null) !== null) {
            $term = (string) $filters['q'];
            $eiin = (new EiinNormalizer)->normalize($term);

            $query->where(fn (Builder $search) => $search
                ->where('name', 'like', $this->likeTerm($term))
                ->orWhere('name_en', 'like', $this->likeTerm($term))
                ->when($eiin !== null, fn (Builder $byEiin) => $byEiin->orWhere('eiin', $eiin)));
        }

        return $query->orderBy('name')->orderBy('id');
    }
}
