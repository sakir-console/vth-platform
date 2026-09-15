<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\Institute\Http\Requests\Concerns\InstructorApplicationInput;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A signed-in account applies to teach at an institute. The account's
 * credentials and identifiers are never part of this request.
 */
final class StoreInstructorApplicationRequest extends FormRequest
{
    use InstructorApplicationInput;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...ProhibitedInput::rules('status', 'password', 'phone', 'email', 'display_name'),
            ...$this->applicationRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return $this->applicationAttributes();
    }
}
