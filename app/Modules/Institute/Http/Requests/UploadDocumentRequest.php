<?php

namespace App\Modules\Institute\Http\Requests;

use App\Modules\Institute\Documents\DocumentInspector;
use App\Modules\Institute\Documents\InspectedDocument;
use App\Modules\Institute\Rules\AllowedDocument;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use LogicException;

final class UploadDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'max:'.intdiv((int) config('vth.institutes.documents.max_bytes'), 1024), new AllowedDocument],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['file' => __('institutes.fields.file')];
    }

    public function uploadedFile(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : throw new LogicException('Validated upload is missing.');
    }

    public function inspected(): InspectedDocument
    {
        return (new DocumentInspector)->inspect($this->uploadedFile()) ?? throw new LogicException('Validated upload failed inspection.');
    }
}
