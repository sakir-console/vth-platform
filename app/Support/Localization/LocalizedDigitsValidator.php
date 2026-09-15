<?php

namespace App\Support\Localization;

use Illuminate\Validation\Validator;

/**
 * The validator substitutes rule placeholders such as :min itself (not the
 * translator), so finished Bangla validation messages have their digits
 * rendered in Bengali here. Rule parameters and submitted values stay numeric.
 */
final class LocalizedDigitsValidator extends Validator
{
    /**
     * @param  string  $message
     * @param  string  $attribute
     * @param  string  $rule
     * @param  array<int, mixed>  $parameters
     * @return string
     */
    public function makeReplacements($message, $attribute, $rule, $parameters)
    {
        $message = parent::makeReplacements($message, $attribute, $rule, $parameters);

        return $this->translator->getLocale() === 'bn'
            ? LocalizedDigitsTranslator::toBengaliDigits($message)
            : $message;
    }
}
