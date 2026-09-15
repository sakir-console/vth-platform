<?php

namespace App\Modules\Institute\Rules;

use App\Modules\Institute\Support\EiinNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Format check only; never an official verification.
 */
final class EiinFormat implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value !== null && (! is_string($value) || (new EiinNormalizer)->normalize($value) === null)) {
            $fail('institutes.validation.eiin_format')->translate();
        }
    }
}
