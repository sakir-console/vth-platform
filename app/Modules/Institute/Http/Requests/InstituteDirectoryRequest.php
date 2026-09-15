<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\Institute\Access\FeatureKey;
use App\Modules\Institute\Enums\InstituteStatus;
use App\Modules\Institute\Models\Institute;
use App\Modules\Institute\Support\EiinNormalizer;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Public institute search: by name (Bangla or English) or by the exact
 * normalised EIIN (Bangla or Latin digits, spaces and hyphens removed,
 * leading zeros kept, no fixed length). Only active institutes whose setup is
 * complete and whose feature for the search purpose (instructor applications
 * by default, student enrolment or guardian link requests) is enabled are
 * listed, and results never include the EIIN or contact details. The actions
 * refuse a disabled feature again, so the filter is only a convenience.
 */
final class InstituteDirectoryRequest extends ListRequest
{
    private const PURPOSES = [
        'instructor' => FeatureKey::InstructorOnboarding,
        'student' => FeatureKey::StudentOnboarding,
        'guardian_link' => FeatureKey::GuardianLinks,
    ];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['required', 'string', 'max:100'],
            'purpose' => ['sometimes', 'string', Rule::in(array_keys(self::PURPOSES))],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('q') && $this->eiin() === null && mb_strlen($this->term()) < 2) {
                $validator->errors()->add('q', __('instructors.validation.search_too_short'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['q' => __('instructors.fields.q'), 'purpose' => __('instructors.fields.purpose')];
    }

    /**
     * @return Collection<int, Institute>
     */
    public function results(): Collection
    {
        $term = $this->term();
        $eiin = $this->eiin();
        $feature = self::PURPOSES[(string) $this->validated('purpose', 'instructor')];
        $setting = fn (bool $enabled) => fn (QueryBuilder $query) => $query->selectRaw('1')
            ->from('institute_feature_states as features')
            ->whereColumn('features.institute_id', 'institutes.id')
            ->where('features.feature_key', $feature->value)
            ->where('features.enabled', $enabled);

        return Institute::query()
            ->where('status', InstituteStatus::Active)
            ->whereNotNull('setup_completed_at')
            ->when(
                $feature->defaultEnabled(),
                fn (Builder $query) => $query->whereNotExists($setting(false)),
                fn (Builder $query) => $query->whereExists($setting(true)),
            )
            ->where(fn (Builder $search) => $search
                ->where('name', 'like', $this->likeTerm($term))
                ->orWhere('name_en', 'like', $this->likeTerm($term))
                ->when($eiin !== null, fn (Builder $byEiin) => $byEiin->orWhere('eiin', $eiin)))
            ->orderBy('name')
            ->orderBy('id')
            ->limit((int) config('vth.instructors.directory_results'))
            ->get();
    }

    private function term(): string
    {
        $value = $this->input('q');

        return is_string($value) ? trim($value) : '';
    }

    private function eiin(): ?string
    {
        return (new EiinNormalizer)->normalize($this->term());
    }
}
