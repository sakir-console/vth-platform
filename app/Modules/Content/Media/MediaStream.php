<?php

namespace App\Modules\Content\Media;

use App\Modules\Content\Models\MediaAsset;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Streams a stored media file (spec §5.11, D-138). Callers authorise the
 * request and check that the asset is stored before building the stream,
 * so a 304 is only ever answered to an authorised caller. The response is
 * private and revalidated on every use (`private, no-cache` with the stored
 * SHA-256 as ETag), sandboxed, never sniffed, and supports a single byte
 * range (206, or 416 for an invalid range). Symfony's automatic ETag and
 * Last-Modified are off: the ETag is the stored hash. A Lottie animation
 * streams as `application/json` (Phase 4, §5.9).
 */
final class MediaStream
{
    /** @var array<string, string> */
    private const EXTENSIONS = ['image/webp' => 'webp', 'audio/mpeg' => 'mp3', 'application/json' => 'json'];

    public static function response(MediaAsset $asset, Request $request): Response
    {
        $extension = self::EXTENSIONS[$asset->mime_type] ?? 'bin';
        $response = new BinaryFileResponse(
            Storage::disk($asset->disk)->path($asset->storage_path),
            200,
            [
                'Content-Type' => $asset->mime_type,
                'Content-Disposition' => 'inline; filename="'.$asset->id.'.'.$extension.'"',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'; sandbox",
                'Cache-Control' => 'private, no-cache',
                'ETag' => '"'.$asset->sha256.'"',
                'Referrer-Policy' => 'no-referrer',
                'Cross-Origin-Resource-Policy' => 'same-origin',
                'Accept-Ranges' => 'bytes',
            ],
            false,
            null,
            false,
            false,
        );

        if ($response->isNotModified($request)) {
            return $response;
        }

        return $response->prepare($request);
    }
}
