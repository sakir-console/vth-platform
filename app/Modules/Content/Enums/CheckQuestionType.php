<?php

namespace App\Modules\Content\Enums;

/**
 * The five check question types, presented as mini-games (D-150, D-191):
 * tap the right answer, a whole number, match pairs, put in order and fill
 * in the blank. Grading is server-side and all-or-nothing.
 */
enum CheckQuestionType: string
{
    case Choice = 'choice';
    case Number = 'number';
    case Match = 'match';
    case Order = 'order';
    case Blank = 'blank';

    /**
     * Options (word tiles) exist only on choice and blank questions.
     */
    public function hasOptions(): bool
    {
        return $this === self::Choice || $this === self::Blank;
    }

    /**
     * Items (pairs or ordered items) exist only on match and order questions.
     */
    public function hasItems(): bool
    {
        return $this === self::Match || $this === self::Order;
    }
}
