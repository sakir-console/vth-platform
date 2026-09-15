<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\Institute\Support\ApplicationFields;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Institute fields for a new draft of an existing account.
 */
class ApplicationFieldsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ApplicationFields::rules();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ApplicationFields::attributes();
    }

    /**
     * @return array<string, mixed>
     */
    public function values(): array
    {
        return ApplicationFields::normalize($this->safe()->only(ApplicationFields::ALL));
    }
}
