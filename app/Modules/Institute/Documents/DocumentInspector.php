<?php

namespace App\Modules\Institute\Documents;

use finfo;
use Illuminate\Http\UploadedFile;
use Throwable;

/**
 * Accepts only PDF, JPG/JPEG and PNG files whose permitted extension, the
 * MIME type detected from the content (not the client's claim) and the file
 * signature all agree, within the size limit. Files are stored unchanged;
 * malware scanning is a production-readiness requirement (scan_status).
 */
final class DocumentInspector
{
    /** @var array<string, string> */
    public const TYPES = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png'];

    private const MAX_IMAGE_SIDE = 12000;

    public function inspect(UploadedFile $file): ?InspectedDocument
    {
        $path = $file->isValid() ? $file->getRealPath() : false;
        $extension = strtolower($file->getClientOriginalExtension());
        $expected = self::TYPES[$extension] ?? null;
        $size = $file->getSize();

        if ($path === false || $expected === null || $size === false || $size <= 0 || $size > (int) config('vth.institutes.documents.max_bytes')) {
            return null;
        }

        if ((new finfo(FILEINFO_MIME_TYPE))->file($path) !== $expected || ! $this->hasExpectedSignature($path, $expected)) {
            return null;
        }

        return new InspectedDocument(
            $extension,
            $expected,
            $size,
            (string) hash_file('sha256', $path),
            DocumentFilename::sanitize($file->getClientOriginalName(), $extension),
        );
    }

    private function hasExpectedSignature(string $path, string $mimeType): bool
    {
        if ($mimeType === 'application/pdf') {
            $handle = fopen($path, 'rb');

            if ($handle === false) {
                return false;
            }

            $header = fread($handle, 5);
            fclose($handle);

            return $header === '%PDF-';
        }

        try {
            $image = getimagesize($path);
        } catch (Throwable) {
            return false;
        }

        $type = $mimeType === 'image/png' ? IMAGETYPE_PNG : IMAGETYPE_JPEG;

        return is_array($image) && $image[2] === $type
            && $image[0] > 0 && $image[1] > 0
            && $image[0] <= self::MAX_IMAGE_SIDE && $image[1] <= self::MAX_IMAGE_SIDE;
    }
}
