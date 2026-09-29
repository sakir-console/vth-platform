<?php

namespace App\Modules\Content\Media;

/**
 * The outcome of LottieValidator::inspect(): either the normalised JSON
 * with the composition's size and length, or the reason of the refusal
 * (one of REASONS, each a `media.lottie.<reason>` message).
 */
final readonly class LottieResult
{
    /** The 22 refusal reasons, in the order of the rules (spec §5.9). */
    public const REASONS = [
        'too_large', 'invalid_json', 'too_deep', 'too_many_nodes', 'not_lottie', 'unknown_key', 'frame_rate', 'duration',
        'dimensions', 'three_d', 'layer_type', 'too_many_layers', 'expressions', 'effects', 'image_asset', 'external_reference',
        'fonts', 'precomp_reference', 'parent_reference', 'value_range', 'time_remap', 'flashing',
    ];

    private function __construct(
        public ?string $json,
        public ?int $width,
        public ?int $height,
        public ?int $durationMs,
        public ?string $reason,
    ) {}

    public static function accepted(string $json, int $width, int $height, int $durationMs): self
    {
        return new self($json, $width, $height, $durationMs, null);
    }

    public static function refused(string $reason): self
    {
        return new self(null, null, null, null, $reason);
    }

    public function passed(): bool
    {
        return $this->reason === null;
    }
}
