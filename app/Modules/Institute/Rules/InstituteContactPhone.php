<?php

namespace App\Modules\Institute\Rules;

use App\Modules\Institute\Support\InstituteContactNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class InstituteContactPhone implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && (! is_string($value) || (new InstituteContactNormalizer)->phone($value) === null)) {
            $fail('institutes.validation.contact_phone')->translate();
        }
    }
}
