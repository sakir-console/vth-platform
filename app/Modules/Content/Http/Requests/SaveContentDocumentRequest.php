<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Enums\Variant;
use App\Modules\Content\Support\ContentDocument;
use App\Modules\Curriculum\Support\DocumentShape;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Localization\BengaliDigits;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * The whole lesson document of a draft (ContentDocumentInput, spec §5.5),
 * pinned to `version`. The body limit has already been applied by
 * LimitRequestBody; prepareForValidation() runs the structural pre-check
 * (§6.1) before any rule is built and turns Bengali digits in numbers into
 * ASCII. The metadata rules run here; the blocks are checked against their
 * schemas by ContentDocument once these rules pass.
 */
final class SaveContentDocumentRequest extends FormRequest
{
    private const NUMBERS = ['version', 'page_start', 'page_end', 'estimated_minutes'];

    private ?ContentDocument $document = null;

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentAuthor->value);
    }

    protected function prepareForValidation(): void
    {
        // Laravel prepares before it authorizes; the permission answers first (§5.3).
        if (! $this->authorize()) {
            $this->failedAuthorization();
        }

        $limits = config('vth.content');
        $studio = config('vth.studio');

        DocumentShape::check(
            $this->all(),
            [
                'variants.*' => (int) $limits['max_blocks_per_variant'],
                'learning_concept_ids' => (int) $limits['max_concepts'],
            ],
            ['variants.*' => ['variants', (int) $limits['max_blocks']]],
            (int) $studio['document_max_other_entries'],
            (int) $studio['document_max_depth'],
            (int) $studio['document_max_entries'],
            fn (string $path): string => self::attributeOf($path),
        );

        $input = $this->all();

        foreach (self::NUMBERS as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = trim(BengaliDigits::toLatin($input[$field]));
            }
        }

        $this->replace($input);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $variants = implode(',', Variant::values());
        $text = fn (int $max): array => ['nullable', 'string', 'max:'.$max];
        $page = ['nullable', 'integer', 'between:1,999'];

        return [
            ...array_fill_keys(ContentDocument::PROHIBITED, ['prohibited']),
            'version' => ['required', 'integer', 'min:1'],
            'title' => ['present', 'array:bn,en'],
            'title.bn' => [...$text(150), 'required_with:summary.bn'],
            'title.en' => [...$text(150), 'required_with:summary.en'],
            'summary' => ['present', 'array:bn,en'],
            'summary.bn' => $text(300),
            'summary.en' => $text(300),
            'curriculum_topic_id' => ['nullable', 'string', 'ulid'],
            'curriculum_exercise_id' => ['nullable', 'string', 'ulid'],
            'learning_concept_ids' => ['present', 'list', 'max:'.config('vth.content.max_concepts')],
            'learning_concept_ids.*' => ['string', 'ulid'],
            'page_start' => [...$page, 'required_with:page_end'],
            'page_end' => [...$page, 'required_with:page_start', 'gte:page_start'],
            'estimated_minutes' => ['nullable', 'integer', 'between:1,30'],
            'variants' => ['required', 'array:'.$variants, 'required_array_keys:'.$variants],
            'variants.*' => ['present', 'list', 'max:'.config('vth.content.max_blocks_per_variant')],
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
     * Block rules that need no database: schemas, cleaning, distinct ids.
     */
    protected function passedValidation(): void
    {
        $this->document = ContentDocument::parse($this->all());
    }

    public function version(): int
    {
        return (int) $this->validated('version');
    }

    public function document(): ContentDocument
    {
        return $this->document ?? ContentDocument::parse($this->all());
    }

    /**
     * The display name of a document path: its last named segment.
     */
    public static function attributeOf(string $path): string
    {
        $named = array_values(array_filter(explode('.', $path), fn (string $segment): bool => $segment !== '*' && ! ctype_digit($segment) && ! in_array($segment, ['bn', 'en'], true)));

        return BlockSchema::attribute($named === [] ? 'document' : $named[count($named) - 1]);
    }
}
