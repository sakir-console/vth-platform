<?php

namespace App\Modules\Institute\Support;

use App\Modules\Institute\Enums\InstituteType;
use App\Modules\Institute\Models\InstituteApplication;
use App\Modules\Institute\Rules\EiinFormat;
use App\Modules\Institute\Rules\InstituteContactEmail;
use App\Modules\Institute\Rules\InstituteContactPhone;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The institute fields an applicant provides: format rules for drafts,
 * normalisation, completeness at submission and the submission snapshot.
 */
final class ApplicationFields
{
    /** @var list<string> */
    public const ALL = [
        'institute_name', 'institute_name_en', 'has_eiin', 'eiin', 'institute_type', 'address_line',
        'division', 'district', 'upazila', 'union_name', 'contact_phone', 'contact_email', 'head_name', 'head_designation',
    ];

    /** @var list<string> */
    public const REQUIRED_FOR_SUBMISSION = [
        'institute_name', 'has_eiin', 'institute_type', 'address_line', 'division', 'district', 'contact_phone', 'head_name', 'head_designation',
    ];

    /** @var list<string> */
    private const TEXT = ['institute_name', 'institute_name_en', 'address_line', 'upazila', 'union_name', 'head_name', 'head_designation'];

    /**
     * Format rules. Every field is optional so drafts can be saved partly.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            'institute_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'institute_name_en' => ['sometimes', 'nullable', 'string', 'max:200'],
            'has_eiin' => ['sometimes', 'nullable', 'boolean'],
            'eiin' => ['sometimes', 'nullable', 'string', 'max:40', new EiinFormat],
            'institute_type' => ['sometimes', 'nullable', 'string', Rule::enum(InstituteType::class)],
            'address_line' => ['sometimes', 'nullable', 'string', 'max:255'],
            'division' => ['sometimes', 'nullable', 'string', Rule::in(BangladeshLocations::divisions())],
            'district' => ['sometimes', 'nullable', 'string', Rule::in(BangladeshLocations::districts())],
            'upazila' => ['sometimes', 'nullable', 'string', 'max:100'],
            'union_name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'contact_phone' => ['sometimes', 'nullable', 'string', 'max:40', new InstituteContactPhone],
            'contact_email' => ['sometimes', 'nullable', 'string', 'max:254', new InstituteContactEmail],
            'head_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'head_designation' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return array_combine(self::ALL, array_map(fn (string $field) => __("institutes.fields.{$field}"), self::ALL));
    }

    /**
     * Normalised values for the validated fields that were sent.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function normalize(array $validated): array
    {
        $values = [];

        foreach (self::ALL as $field) {
            if (! array_key_exists($field, $validated)) {
                continue;
            }

            $value = $validated[$field];

            $values[$field] = match (true) {
                $value === null => null,
                $field === 'has_eiin' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                $field === 'eiin' => (new EiinNormalizer)->normalize((string) $value),
                $field === 'contact_phone' => (new InstituteContactNormalizer)->phone((string) $value),
                $field === 'contact_email' => (new InstituteContactNormalizer)->email((string) $value),
                in_array($field, self::TEXT, true) => self::text((string) $value),
                default => (string) $value,
            };
        }

        return $values;
    }

    /**
     * Applies values, keeping the EIIN consistent with has_eiin and the
     * district inside the chosen division.
     *
     * @param  array<string, mixed>  $values
     */
    public static function apply(InstituteApplication $application, array $values): void
    {
        $application->forceFill($values);

        if ($application->has_eiin === false) {
            $application->eiin = null;
        }

        if ($application->division !== null && $application->district !== null
            && ! BangladeshLocations::isDistrictOf($application->district, $application->division)) {
            throw ValidationException::withMessages(['district' => [__('institutes.validation.district_division')]]);
        }
    }

    /**
     * @return array<string, list<string>>
     */
    public static function completenessErrors(InstituteApplication $application): array
    {
        $errors = [];

        foreach (self::REQUIRED_FOR_SUBMISSION as $field) {
            if ($application->getAttribute($field) === null) {
                $errors[$field] = [__('institutes.validation.required_for_submission', ['attribute' => __("institutes.fields.{$field}")])];
            }
        }

        if ($application->has_eiin === true && $application->eiin === null) {
            $errors['eiin'] = [__('institutes.validation.eiin_required')];
        }

        return $errors;
    }

    /**
     * @return array<string, mixed>
     */
    public static function snapshot(InstituteApplication $application): array
    {
        $snapshot = [];

        foreach (self::ALL as $field) {
            $value = $application->getAttribute($field);
            $snapshot[$field] = $value instanceof InstituteType ? $value->value : $value;
        }

        return $snapshot;
    }

    /**
     * Collapses whitespace and removes control and bidirectional override
     * characters; joiners used in Bangla text are kept.
     */
    private static function text(string $value): ?string
    {
        $clean = trim((string) preg_replace(['/\s+/u', '/[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u'], [' ', ''], $value));

        return $clean === '' ? null : $clean;
    }
}
