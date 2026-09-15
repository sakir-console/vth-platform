<?php

namespace App\Modules\Institute\Rules;

use App\Modules\Institute\Documents\DocumentInspector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class AllowedDocument implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || (new DocumentInspector)->inspect($value) === null) {
            $fail('institutes.documents.invalid_type')->translate();
        }
    }
}
