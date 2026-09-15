<?php

namespace App\Support\Localization;

use Illuminate\Translation\Translator;

/**
 * Renders numeric placeholder values (for example :min in validation
 * messages) with Bengali digits when the message is Bangla. The values
 * clients receive elsewhere stay numeric; only message text changes.
 */
final class LocalizedDigitsTranslator extends Translator
{
    private const BENGALI_DIGITS = ['0' => '০', '1' => '১', '2' => '২', '3' => '৩', '4' => '৪', '5' => '৫', '6' => '৬', '7' => '৭', '8' => '৮', '9' => '৯'];

    /** @var list<string> */
    private const BENGALI_DIGIT_LOCALES = ['bn'];

    public static function toBengaliDigits(string $value): string
    {
        return strtr($value, self::BENGALI_DIGITS);
    }

    /**
     * @param  string  $line
     * @param  array<string, mixed>  $replace
     * @return string
     */
    protected function makeReplacements($line, array $replace)
    {
        if (in_array($this->getLocale(), self::BENGALI_DIGIT_LOCALES, true)) {
            foreach ($replace as $key => $value) {
                if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d+(?:\.\d+)?$/', $value) === 1)) {
                    $replace[$key] = self::toBengaliDigits((string) $value);
                }
            }
        }

        return parent::makeReplacements($line, $replace);
    }
}
