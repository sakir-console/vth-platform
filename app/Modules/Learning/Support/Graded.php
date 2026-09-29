<?php

namespace App\Modules\Learning\Support;

/**
 * A graded mini-game answer (spec §6.13): whether it is right, what is
 * stored (the chosen option, the number, or the item positions joined by
 * commas), and which text explains a mistake: the chosen option
 * (`option:<id>`, for choice and blank, right or wrong) or the question's
 * hint (`hint`, for a wrong number, match or order answer), never the
 * right answer and never a pair's feedback.
 */
final readonly class Graded
{
    public const HINT = 'hint';

    public function __construct(
        public bool $correct,
        public ?string $optionId = null,
        public ?int $numberValue = null,
        public ?string $arrangement = null,
        public ?string $feedbackRef = null,
    ) {}

    /**
     * The option whose feedback is shown, when the reference names one.
     */
    public function feedbackOptionId(): ?string
    {
        return $this->feedbackRef !== null && str_starts_with($this->feedbackRef, 'option:')
            ? substr($this->feedbackRef, 7)
            : null;
    }

    public function showsHint(): bool
    {
        return $this->feedbackRef === self::HINT;
    }

    /**
     * The stored arrangement as positions.
     *
     * @return list<int>
     */
    public function positions(): array
    {
        return $this->arrangement === null ? [] : array_map('intval', explode(',', $this->arrangement));
    }
}
