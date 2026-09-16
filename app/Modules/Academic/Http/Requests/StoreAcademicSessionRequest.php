<?php

namespace App\Modules\Academic\Http\Requests;

use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Modules\Institute\Access\CurrentInstitute;
use App\Modules\Institute\Http\Requests\ProhibitedInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * A session name (free text, unique per institute) and explicit valid dates;
 * the page suggests January to December. At most two years long.
 */
class StoreAcademicSessionRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(CurrentInstitute::class)->authorize(PermissionKey::InstituteAcademicStructureManage);

        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status', 'activated_at', 'closed_at', 'created_by_user_id'),
            'name' => ['required', 'string', 'min:1', 'max:60'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after:starts_on'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->hasAny(['starts_on', 'ends_on'])) {
                return;
            }

            if (Carbon::parse((string) $this->input('starts_on'))->addYears(2)->lt(Carbon::parse((string) $this->input('ends_on')))) {
                $validator->errors()->add('ends_on', __('academics.validation.session_too_long'));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('academics.fields.name'),
            'starts_on' => __('academics.fields.starts_on'),
            'ends_on' => __('academics.fields.ends_on'),
            'version' => __('academics.fields.version'),
        ];
    }

    public function sessionName(): string
    {
        return (string) $this->validated('name');
    }

    public function startsOn(): string
    {
        return (string) $this->validated('starts_on');
    }

    public function endsOn(): string
    {
        return (string) $this->validated('ends_on');
    }
}
