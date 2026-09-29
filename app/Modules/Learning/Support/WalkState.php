<?php

namespace App\Modules\Learning\Support;

/**
 * The replayed state of a foundation walk (spec §6.8): the prerequisite
 * graph of the pinned curriculum version, the frame stack (root first),
 * the visited concepts, the number of probes used, whether any learn step
 * passed, and whether the walk has ended. Immutable: every change returns
 * a new state.
 */
final readonly class WalkState
{
    /**
     * @param  array<string, list<string>>  $graph  concept => its prerequisites in the pinned version, by version position then id
     * @param  list<Frame>  $frames
     * @param  array<string, true>  $visited
     */
    public function __construct(
        public string $root,
        public array $graph,
        public array $frames,
        public array $visited,
        public int $probesUsed = 0,
        public bool $learnPassed = false,
        public bool $ended = false,
    ) {}

    /**
     * @param  array<string, list<string>>  $graph
     */
    public static function start(string $root, array $graph): self
    {
        return new self($root, $graph, [new Frame($root, 0)], [$root => true]);
    }

    public function top(): ?Frame
    {
        return $this->frames === [] ? null : $this->frames[count($this->frames) - 1];
    }

    public function atRoot(): bool
    {
        return count($this->frames) === 1;
    }

    public function isVisited(string $concept): bool
    {
        return isset($this->visited[$concept]);
    }

    /**
     * The top frame's next candidate: its first prerequisite not visited.
     */
    public function candidate(): ?string
    {
        $top = $this->top();

        foreach ($top === null ? [] : ($this->graph[$top->concept] ?? []) as $prerequisite) {
            if (! $this->isVisited($prerequisite)) {
                return $prerequisite;
            }
        }

        return null;
    }

    public function visit(string $concept): self
    {
        return new self($this->root, $this->graph, $this->frames, self::with($this->visited, $concept), $this->probesUsed, $this->learnPassed, $this->ended);
    }

    public function probed(): self
    {
        return new self($this->root, $this->graph, $this->frames, $this->visited, $this->probesUsed + 1, $this->learnPassed, $this->ended);
    }

    public function push(Frame $frame): self
    {
        return new self($this->root, $this->graph, [...$this->frames, $frame], self::with($this->visited, $frame->concept), $this->probesUsed, $this->learnPassed, $this->ended);
    }

    public function pop(): self
    {
        return new self($this->root, $this->graph, array_slice($this->frames, 0, -1), $this->visited, $this->probesUsed, $this->learnPassed, $this->ended);
    }

    public function attempted(): self
    {
        $frames = $this->frames;
        $top = array_pop($frames);

        return $top === null ? $this : new self($this->root, $this->graph, [...$frames, $top->withAttempt()], $this->visited, $this->probesUsed, $this->learnPassed, $this->ended);
    }

    public function withLearnPassed(): self
    {
        return new self($this->root, $this->graph, $this->frames, $this->visited, $this->probesUsed, true, $this->ended);
    }

    public function end(): self
    {
        return new self($this->root, $this->graph, $this->frames, $this->visited, $this->probesUsed, $this->learnPassed, true);
    }

    /**
     * @param  array<string, true>  $visited
     * @return array<string, true>
     */
    private static function with(array $visited, string $concept): array
    {
        $visited[$concept] = true;

        return $visited;
    }
}
