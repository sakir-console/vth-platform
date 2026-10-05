<?php

namespace App\Modules\Curriculum\Http\Requests;

use App\Modules\Curriculum\Enums\ConceptRole;
use App\Modules\Curriculum\Enums\SectionTerm;
use App\Modules\Curriculum\Enums\TopicConceptRelation;
use App\Modules\Curriculum\Support\CurriculumDocument;
use App\Modules\Curriculum\Support\DocumentShape;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Localization\BengaliDigits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * The whole outline of a draft (CurriculumDocumentInput, spec §5.4), pinned
 * to `version`. The body limit has already been applied by LimitRequestBody;
 * prepareForValidation() runs the structural pre-check before any rule is
 * built and turns Bengali digits in numbers into ASCII. Rules that need no
 * database run in CurriculumDocument after the rules pass.
 *
 * Phase 5 (spec §5.1): the optional `misconceptions` list (absent =
 * unchanged); its server-owned fields are prohibited and it is counted by
 * the structural pre-check.
 */
final class SaveCurriculumDocumentRequest extends FormRequest
{
    /** Server-owned fields, refused anywhere in the document. */
    public const PROHIBITED = ['lineage_id', 'status', 'author_user_id', 'curriculum_id', 'version_number', 'document_sha256', 'published_by_user_id', 'subject_id'];

    private const LEVELS = ['', 'chapters.*.', 'chapters.*.topics.*.', 'chapters.*.topics.*.exercises.*.', 'chapters.*.topics.*.concepts.*.', 'concepts.*.', 'prerequisites.*.', 'misconceptions.*.'];

    /** Server-owned fields of a catalogued misconception (spec §5.1). */
    private const MISCONCEPTION_PROHIBITED = ['learning_misconception_id', 'position', 'id'];

    private const NUMBERS = [
        'version', 'page_count', 'chapters.*.number', 'chapters.*.page_start', 'chapters.*.page_end',
        'chapters.*.topics.*.page_start', 'chapters.*.topics.*.page_end', 'chapters.*.topics.*.exercises.*.page_number', 'concepts.*.level_number',
    ];

    private ?CurriculumDocument $document = null;

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformCurriculumAuthor->value);
    }

    protected function prepareForValidation(): void
    {
        // Laravel prepares before it authorizes; the permission answers first (§5.3).
        if (! $this->authorize()) {
            $this->failedAuthorization();
        }

        $limits = config('vth.curriculum');
        $studio = config('vth.studio');

        DocumentShape::check(
            $this->all(),
            [
                'chapters' => (int) $limits['max_chapters'],
                'chapters.*.topics' => (int) $limits['max_topics_per_chapter'],
                'chapters.*.topics.*.exercises' => (int) $limits['max_exercises_per_topic'],
                'chapters.*.topics.*.concepts' => (int) $limits['max_topic_concepts'],
                'concepts' => (int) $limits['max_concepts'],
                'prerequisites' => (int) $limits['max_prerequisites'],
                // Phase 5 (spec §5.1).
                'misconceptions' => (int) config('vth.misconceptions.per_version_max'),
            ],
            [
                'chapters.*.topics' => ['chapters', (int) $limits['max_topics']],
                'chapters.*.topics.*.exercises' => ['chapters', (int) $limits['max_exercises']],
            ],
            (int) $studio['document_max_other_entries'],
            (int) $studio['document_max_depth'],
            (int) $studio['document_max_entries'],
            fn (string $path): string => self::attributeOf($path),
        );

        $input = $this->all();

        foreach (self::NUMBERS as $pattern) {
            self::latinDigits($input, explode('.', $pattern));
        }

        $this->replace($input);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $text = fn (int $max): array => ['nullable', 'string', 'max:'.$max];
        $page = ['nullable', 'integer', 'between:1,999'];
        $prohibited = [];

        foreach (self::LEVELS as $level) {
            foreach (self::PROHIBITED as $field) {
                $prohibited[$level.$field] = ['prohibited'];
            }
        }

        foreach (self::MISCONCEPTION_PROHIBITED as $field) {
            $prohibited['misconceptions.*.'.$field] = ['prohibited'];
        }

        $misconceptionText = ['nullable', 'string'];

        return [
            ...$prohibited,
            'version' => ['required', 'integer', 'min:1'],
            'textbook_edition' => ['required', 'string', 'max:40'],
            'section_term' => ['required', 'string', Rule::enum(SectionTerm::class)],
            'page_count' => $page,
            'textbook_title' => ['present', 'array:bn,en'],
            'textbook_title.bn' => $text(150),
            'textbook_title.en' => $text(150),
            'chapters' => ['present', 'array', 'max:'.config('vth.curriculum.max_chapters')],
            'chapters.*' => ['array'],
            'chapters.*.id' => ['nullable', 'string', 'ulid'],
            'chapters.*.number' => ['required', 'integer', 'between:1,99'],
            'chapters.*.page_start' => [...$page, 'required_with:chapters.*.page_end'],
            'chapters.*.page_end' => [...$page, 'required_with:chapters.*.page_start', 'gte:chapters.*.page_start'],
            'chapters.*.title' => ['present', 'array:bn,en'],
            'chapters.*.title.bn' => $text(150),
            'chapters.*.title.en' => $text(150),
            'chapters.*.topics' => ['present', 'array', 'max:'.config('vth.curriculum.max_topics_per_chapter')],
            'chapters.*.topics.*' => ['array'],
            'chapters.*.topics.*.id' => ['nullable', 'string', 'ulid'],
            'chapters.*.topics.*.page_start' => [...$page, 'required_with:chapters.*.topics.*.page_end'],
            'chapters.*.topics.*.page_end' => [...$page, 'required_with:chapters.*.topics.*.page_start', 'gte:chapters.*.topics.*.page_start'],
            'chapters.*.topics.*.title' => ['present', 'array:bn,en'],
            'chapters.*.topics.*.title.bn' => $text(150),
            'chapters.*.topics.*.title.en' => $text(150),
            'chapters.*.topics.*.exercises' => ['present', 'array', 'max:'.config('vth.curriculum.max_exercises_per_topic')],
            'chapters.*.topics.*.exercises.*' => ['array'],
            'chapters.*.topics.*.exercises.*.id' => ['nullable', 'string', 'ulid'],
            'chapters.*.topics.*.exercises.*.page_number' => ['required', 'integer', 'between:1,999'],
            'chapters.*.topics.*.exercises.*.label' => ['required', 'string', 'max:100'],
            'chapters.*.topics.*.concepts' => ['present', 'array', 'max:'.config('vth.curriculum.max_topic_concepts')],
            'chapters.*.topics.*.concepts.*' => ['array'],
            'chapters.*.topics.*.concepts.*.key' => ['required', 'string', 'max:64'],
            'chapters.*.topics.*.concepts.*.relation' => ['required', 'string', Rule::enum(TopicConceptRelation::class)],
            'concepts' => ['present', 'array', 'max:'.config('vth.curriculum.max_concepts')],
            'concepts.*' => ['array'],
            'concepts.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,63}$/'],
            'concepts.*.role' => ['required', 'string', Rule::enum(ConceptRole::class)],
            'concepts.*.level_number' => ['nullable', 'integer', 'between:1,12', 'prohibited_if:concepts.*.role,taught'],
            'concepts.*.name' => ['present', 'array:bn,en'],
            'concepts.*.name.bn' => [...$text(120), 'required_with:concepts.*.description.bn'],
            'concepts.*.name.en' => [...$text(120), 'required_with:concepts.*.description.en'],
            'concepts.*.description' => ['present', 'array:bn,en'],
            'concepts.*.description.bn' => $text(500),
            'concepts.*.description.en' => $text(500),
            'prerequisites' => ['present', 'array', 'max:'.config('vth.curriculum.max_prerequisites')],
            'prerequisites.*' => ['array'],
            'prerequisites.*.concept' => ['required', 'string', 'max:64'],
            'prerequisites.*.requires' => ['required', 'string', 'max:64'],
            // Phase 5 (spec §5.1): lengths are checked after cleaning (CurriculumDocument).
            'misconceptions' => ['sometimes', 'array', 'max:'.config('vth.misconceptions.per_version_max')],
            'misconceptions.*' => ['array'],
            'misconceptions.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,63}$/'],
            'misconceptions.*.concept' => ['required', 'string', 'max:64'],
            'misconceptions.*.title' => ['present', 'array:bn,en'],
            'misconceptions.*.title.bn' => $misconceptionText,
            'misconceptions.*.title.en' => $misconceptionText,
            'misconceptions.*.learner_title' => ['present', 'array:bn,en'],
            'misconceptions.*.learner_title.bn' => $misconceptionText,
            'misconceptions.*.learner_title.en' => $misconceptionText,
            'misconceptions.*.teacher_tip' => ['present', 'array:bn,en'],
            'misconceptions.*.teacher_tip.bn' => $misconceptionText,
            'misconceptions.*.teacher_tip.en' => $misconceptionText,
            'misconceptions.*.guardian_tip' => ['present', 'array:bn,en'],
            'misconceptions.*.guardian_tip.bn' => $misconceptionText,
            'misconceptions.*.guardian_tip.en' => $misconceptionText,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'concepts.*.key.regex' => __('curriculum.validation.key_format'),
            'misconceptions.*.key.regex' => __('curriculum.validation.misconception_key_format'),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (array_keys($this->rules()) as $field) {
            $attributes[$field] = self::attributeOf($field);
        }

        return $attributes;
    }

    /**
     * Rules that need no database: distinct numbers, ids, labels and keys,
     * known concept keys, introductions and edges.
     */
    protected function passedValidation(): void
    {
        $this->document = CurriculumDocument::parse($this->validated());
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function document(): CurriculumDocument
    {
        return $this->document ?? CurriculumDocument::parse($this->validated());
    }

    /**
     * The display name of a document path: its last named segment.
     */
    public static function attributeOf(string $path): string
    {
        $named = array_values(array_filter(explode('.', $path), fn (string $segment): bool => $segment !== '*' && ! ctype_digit($segment) && ! in_array($segment, ['bn', 'en'], true)));
        $field = $named === [] ? 'document' : $named[count($named) - 1];

        if ($field === 'key' && ($named[0] ?? null) === 'misconceptions') {
            $field = 'misconception_key';
        }
        $key = 'curriculum.fields.'.$field;
        $name = __($key);

        return $name === $key ? $field : (string) $name;
    }

    /**
     * @param  array<array-key, mixed>  $node
     * @param  list<string>  $segments
     */
    private static function latinDigits(array &$node, array $segments): void
    {
        $segment = array_shift($segments);

        if ($segment === null) {
            return;
        }

        $keys = $segment === '*' ? array_keys($node) : [$segment];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $node)) {
                continue;
            }

            if ($segments === []) {
                if (is_string($node[$key])) {
                    $node[$key] = trim(BengaliDigits::toLatin($node[$key]));
                }
            } elseif (is_array($node[$key])) {
                self::latinDigits($node[$key], $segments);
            }
        }
    }
}
