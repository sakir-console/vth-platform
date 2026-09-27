<?php

namespace App\Modules\Content\Rules;

use App\Modules\Content\Media\InspectedMedia;
use App\Modules\Content\Media\MediaInspector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A PNG, JPEG or MP3 upload that passes the media inspector (spec §5.11).
 * The inspection result is kept, so the Form Request hands it to the
 * controller and each file is inspected (and re-encoded) only once.
 */
final class AllowedContentMedia implements ValidationRule
{
    private ?InspectedMedia $inspected = null;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $this->inspected = $value instanceof UploadedFile ? (new MediaInspector)->inspect($value) : null;

        if ($this->inspected === null) {
            $fail('media.invalid_file')->translate();
        }
    }

    public function inspected(): ?InspectedMedia
    {
        return $this->inspected;
    }
}
