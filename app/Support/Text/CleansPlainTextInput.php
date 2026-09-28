<?php

namespace App\Support\Text;

/**
 * For Form Requests whose plain-text fields are stored cleaned (PlainText):
 * the fields are cleaned before validation, so length rules count what is
 * stored. A text that is empty after cleaning becomes null, so `required`
 * refuses it with 422 instead of the database refusing it later, and a
 * text made only of control or bidi characters never passes as a reason,
 * message, label or edition.
 */
trait CleansPlainTextInput
{
    /**
     * The dot paths of the plain-text fields.
     *
     * @return list<string>
     */
    abstract protected function plainTextFields(): array;

    protected function prepareForValidation(): void
    {
        $cleaned = [];

        foreach ($this->plainTextFields() as $path) {
            $value = $this->input($path);

            if (is_string($value)) {
                $clean = PlainText::clean($value);
                data_set($cleaned, $path, $clean === '' ? null : $clean);
            }
        }

        foreach ($cleaned as $key => $value) {
            $current = $this->input($key);
            $this->merge([$key => is_array($current) && is_array($value) ? array_replace($current, $value) : $value]);
        }
    }
}
