<?php

namespace App\Modules\Content\Media;

/**
 * The limits of the Lottie validator (`vth.content.media.lottie_*`, spec
 * §5.9, §6.12). The validator itself reads no configuration: tests pass
 * explicit limits, and fromConfig() is the only framework call.
 */
final readonly class LottieLimits
{
    public function __construct(
        public int $maxBytes = 1048576,
        public int $maxDepth = 48,
        public int $maxNodes = 200000,
        public int $maxLayers = 150,
        public int $maxPrecomps = 50,
        public int $maxPrecompDepth = 8,
        public int $maxMasks = 20,
        public int $maxLayerInstances = 300,
        public int $maxParentDepth = 16,
        public int $minSide = 16,
        public int $maxSide = 2048,
        public int $maxFrameRate = 60,
        public int $maxSeconds = 60,
        public int $maxString = 256,
        public int $maxNumber = 1000000,
    ) {}

    public static function fromConfig(): self
    {
        $media = (array) config('vth.content.media');

        return new self(
            (int) $media['lottie_max_bytes'],
            (int) $media['lottie_max_depth'],
            (int) $media['lottie_max_nodes'],
            (int) $media['lottie_max_layers'],
            (int) $media['lottie_max_precomps'],
            (int) $media['lottie_max_precomp_depth'],
            (int) $media['lottie_max_masks'],
            (int) $media['lottie_max_layer_instances'],
            (int) $media['lottie_max_parent_depth'],
            (int) $media['lottie_min_side'],
            (int) $media['lottie_max_side'],
            (int) $media['lottie_max_frame_rate'],
            (int) $media['lottie_max_seconds'],
            (int) $media['lottie_max_string'],
            (int) $media['lottie_max_number'],
        );
    }
}
