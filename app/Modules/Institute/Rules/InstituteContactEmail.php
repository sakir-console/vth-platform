<?php

namespace App\Modules\Institute\Rules;

use App\Modules\Institute\Support\InstituteContactNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class InstituteContactEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && (! is_string($value) || (new InstituteContactNormalizer)->email($value) === null)) {
            $fail('institutes.validation.contact_email')->translate();
        }
    }
}
