<?php

namespace App\Modules\Institute\Documents;

use App\Modules\Institute\Models\InstituteApplicationDocument;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Streams a private document as an attachment after authorisation. The
 * response never exposes the storage path and is not cacheable, sniffable or
 * renderable as an active document.
 */
final class DocumentDownload
{
    public static function response(InstituteApplicationDocument $document): StreamedResponse
    {
        $disk = Storage::disk($document->disk);
        $stream = $disk->exists($document->storage_path) ? $disk->readStream($document->storage_path) : null;

        if (! is_resource($stream)) {
            throw new NotFoundHttpException;
        }

        return new StreamedResponse(function () use ($stream): void {
            fpassthru($stream);
            fclose($stream);
        }, 200, [
            'Content-Type' => $document->mime_type,
            'Content-Length' => (string) $document->size_bytes,
            'Content-Disposition' => HeaderUtils::makeDisposition(
                HeaderUtils::DISPOSITION_ATTACHMENT,
                $document->original_name,
                DocumentFilename::asciiFallback($document->original_name, $document->extension),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store, max-age=0',
            'Referrer-Policy' => 'no-referrer',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ]);
    }
}
