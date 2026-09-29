<?php

namespace App\Modules\Content\Slides;

/**
 * The generated-deck rule's numbers (`vth.content.slides.generated`, spec
 * §5.8, D-186): at most `maxContentBlocks` content blocks per slide, and a
 * hold of `min(holdMax, max(holdMin, base + ⌈chars ÷ charsPerSecond⌉ +
 * imageSeconds × images))` seconds. fromConfig() is the only framework call.
 */
final readonly class SlideTiming
{
    public function __construct(
        public int $maxContentBlocks = 3,
        public int $holdBaseSeconds = 5,
        public int $charsPerSecond = 6,
        public int $imageSeconds = 4,
        public int $holdMinSeconds = 6,
        public int $holdMaxSeconds = 60,
    ) {}

    public static function fromConfig(): self
    {
        $generated = (array) config('vth.content.slides.generated');

        return new self(
            (int) $generated['max_content_blocks'],
            (int) $generated['hold_base_seconds'],
            (int) $generated['chars_per_second'],
            (int) $generated['image_seconds'],
            (int) $generated['hold_min_seconds'],
            (int) $generated['hold_max_seconds'],
        );
    }

    /**
     * The hold time of a generated slide, in milliseconds.
     */
    public function holdMs(int $chars, int $images): int
    {
        $seconds = $this->holdBaseSeconds + intdiv($chars + $this->charsPerSecond - 1, max(1, $this->charsPerSecond)) + $this->imageSeconds * $images;

        return 1000 * min($this->holdMaxSeconds, max($this->holdMinSeconds, $seconds));
    }
}
