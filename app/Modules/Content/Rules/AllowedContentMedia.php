<?php

namespace App\Modules\Content\Rules;

use App\Modules\Content\Media\InspectedMedia;
use App\Modules\Content\Media\LottieResult;
use App\Modules\Content\Media\MediaInspector;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * A PNG, JPEG or MP3 upload, or a Lottie animation (.json), that passes the
 * media inspector (spec §5.11, §5.9). The inspection result is kept, so the
 * Form Request hands it to the controller and each file is inspected (and
 * re-encoded) only once. A refused Lottie is explained by the validator's
 * reason (`media.lottie.<reason>`, an allow-listed key); anything else by
 * `media.invalid_file`.
 */
final class AllowedContentMedia implements ValidationRule
{
    private ?InspectedMedia $inspected = null;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $inspector = new MediaInspector;
        $this->inspected = $value instanceof UploadedFile ? $inspector->inspect($value) : null;

        if ($this->inspected === null) {
            $reason = $inspector->lastReason();

            $fail($reason !== null && in_array($reason, LottieResult::REASONS, true) ? 'media.lottie.'.$reason : 'media.invalid_file')->translate();
        }
    }

    public function inspected(): ?InspectedMedia
    {
        return $this->inspected;
    }
}
