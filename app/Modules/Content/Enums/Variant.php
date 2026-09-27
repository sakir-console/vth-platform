<?php

namespace App\Modules\Content\Enums;

/**
 * The five explanation variants of a lesson, in their fixed order: the
 * primary explanation, then "explain it again" as simpler words, a drawing,
 * a real-life example and small steps.
 */
enum Variant: string
{
    case Primary = 'primary';
    case SimplerWords = 'simpler_words';
    case Drawing = 'drawing';
    case RealLife = 'real_life';
    case SmallSteps = 'small_steps';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $variant): string => $variant->value, self::cases());
    }
}
