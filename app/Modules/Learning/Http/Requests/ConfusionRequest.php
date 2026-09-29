<?php

namespace App\Modules\Learning\Http\Requests;

use App\Modules\Content\Enums\Variant;
use Illuminate\Validation\Rule;

/**
 * L7: "I didn't understand", from the variant the child was shown, with an
 * optional block of that variant.
 */
final class ConfusionRequest extends LearnerWriteRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'from_variant' => ['required', 'string', Rule::in(Variant::values())],
            'block_lineage_id' => ['nullable', 'string', 'ulid'],
        ];
    }

    public function fromVariant(): string
    {
        return (string) $this->validated('from_variant');
    }

    public function blockLineageId(): ?string
    {
        $id = $this->validated('block_lineage_id');

        return is_string($id) ? strtolower($id) : null;
    }
}
