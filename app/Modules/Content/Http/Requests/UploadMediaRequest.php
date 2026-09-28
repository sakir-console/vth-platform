<?php

namespace App\Modules\Content\Http\Requests;

use App\Modules\Content\Media\InspectedMedia;
use App\Modules\Content\Rules\AllowedContentMedia;
use App\Modules\IdentityAccess\Access\PermissionKey;
use App\Support\Text\CleansPlainTextInput;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use LogicException;

/**
 * One image or audio upload with its label (spec §6.3 route 30). The 5 MB
 * size rule runs before the inspector (`bail`), so an oversized file is
 * never decoded; the inspector's result is kept and handed over once.
 */
final class UploadMediaRequest extends FormRequest
{
    use CleansPlainTextInput;

    private ?AllowedContentMedia $media = null;

    public function authorize(): bool
    {
        return Gate::allows(PermissionKey::PlatformContentAuthor->value);
    }

    /**
     * @return list<string>
     */
    protected function plainTextFields(): array
    {
        return ['label'];
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $this->media ??= new AllowedContentMedia;

        return [
            'file' => ['bail', 'required', 'file', 'max:'.intdiv((int) config('vth.content.media.image_max_bytes'), 1024), $this->media],
            'label' => ['required', 'string', 'between:1,120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => __('media.fields.file'), 'label' => __('media.fields.label')];
    }

    public function inspected(): InspectedMedia
    {
        return $this->media?->inspected() ?? throw new LogicException('Validated upload failed inspection.');
    }

    public function label(): string
    {
        return (string) $this->validated('label');
    }
}
