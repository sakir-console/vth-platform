<?php

namespace App\Modules\Content\Slides;

/**
 * One slide of a deck generated from a variant's blocks (spec §5.8,
 * D-186): its 1-based index, its key (the lineage of its first block), its
 * hold time, the lineages of its blocks in order (the narration excluded)
 * and the lineage of its narration audio block. It repeats no text: the
 * player shows the delivered blocks it names.
 */
final readonly class GeneratedSlide
{
    /**
     * @param  list<string>  $blockLineageIds
     */
    public function __construct(
        public int $index,
        public string $key,
        public int $holdMs,
        public array $blockLineageIds,
        public ?string $narrationLineageId,
    ) {}

    /**
     * The DeliveredSlide of kind `blocks` (spec §9.3).
     *
     * @return array{kind: string, index: int, key: string, hold_ms: int, block_lineage_ids: list<string>, narration_lineage_id: string|null}
     */
    public function toArray(): array
    {
        return [
            'kind' => 'blocks',
            'index' => $this->index,
            'key' => $this->key,
            'hold_ms' => $this->holdMs,
            'block_lineage_ids' => $this->blockLineageIds,
            'narration_lineage_id' => $this->narrationLineageId,
        ];
    }
}
