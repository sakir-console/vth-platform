<?php

namespace App\Modules\Content\Media;

/**
 * Keeps only the chain of MPEG audio frames of an MP3 (spec §5.11, audio
 * steps 2–4). A leading ID3v2 tag is skipped; the next bytes must start a
 * valid MPEG-1, MPEG-2 or MPEG-2.5 Layer III frame. Consecutive frames are
 * copied while each one fits, and the walk stops at the first position that
 * does not start a frame, so ID3v2 anywhere else, ID3v1, APE, Lyrics3 and
 * any other trailing bytes are dropped. The frames must be at least the
 * configured minimum and cover at least 95% of the bytes from the first
 * frame to the end of the file.
 */
final class AudioNormalizer
{
    public const MIN_COVERAGE = 0.95;

    private const VERSION_1 = 3;

    private const VERSION_2 = 2;

    private const VERSION_2_5 = 0;

    /** Layer III bit rates in kbit/s by bit-rate index. */
    private const BITRATES = [
        self::VERSION_1 => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 0],
        self::VERSION_2 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0],
        self::VERSION_2_5 => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160, 0],
    ];

    /** Sample rates in Hz by sample-rate index. */
    private const SAMPLE_RATES = [
        self::VERSION_1 => [44100, 48000, 32000],
        self::VERSION_2 => [22050, 24000, 16000],
        self::VERSION_2_5 => [11025, 12000, 8000],
    ];

    /**
     * The frames of an MP3 and their count, or null when the bytes are not
     * an acceptable MP3.
     *
     * @return array{bytes: string, frames: int}|null
     */
    public static function normalize(string $bytes, int $minFrames): ?array
    {
        $length = strlen($bytes);
        $start = self::id3v2Size($bytes);

        if ($start >= $length) {
            return null;
        }

        $offset = $start;
        $frames = [];

        while ($offset + 4 <= $length) {
            $header = self::frameHeader(substr($bytes, $offset, 4));

            if ($header === null || $offset + $header['length'] > $length) {
                break;
            }

            $frames[] = substr($bytes, $offset, $header['length']);
            $offset += $header['length'];
        }

        if ($frames === []) {
            return null;
        }

        $audio = implode('', $frames);

        if (count($frames) < $minFrames || strlen($audio) < self::MIN_COVERAGE * ($length - $start)) {
            return null;
        }

        return ['bytes' => $audio, 'frames' => count($frames)];
    }

    /**
     * The length of a leading ID3v2 tag (header, sync-safe size, and the
     * footer when its flag is set), or 0 when the bytes do not start with
     * one.
     */
    public static function id3v2Size(string $bytes): int
    {
        if (strlen($bytes) < 10 || ! str_starts_with($bytes, 'ID3')) {
            return 0;
        }

        $size = 0;

        for ($i = 6; $i <= 9; $i++) {
            $byte = ord($bytes[$i]);

            if ($byte & 0x80) {
                return 0;
            }

            $size = ($size << 7) | $byte;
        }

        $footer = (ord($bytes[5]) & 0x10) !== 0 ? 10 : 0;

        return 10 + $size + $footer;
    }

    /**
     * Parses a Layer III frame header: sync 0xFFE, a version that is not
     * reserved, layer III, a bit-rate index other than 0 and 15, and a
     * sample-rate index other than 3.
     *
     * @return array{version: string, bitrate: int, sample_rate: int, padding: int, length: int}|null
     */
    public static function frameHeader(string $header): ?array
    {
        if (strlen($header) < 4) {
            return null;
        }

        [$b0, $b1, $b2] = [ord($header[0]), ord($header[1]), ord($header[2])];

        if ($b0 !== 0xFF || ($b1 & 0xE0) !== 0xE0) {
            return null;
        }

        $version = ($b1 >> 3) & 0x03;
        $layer = ($b1 >> 1) & 0x03;
        $bitrateIndex = ($b2 >> 4) & 0x0F;
        $rateIndex = ($b2 >> 2) & 0x03;
        $padding = ($b2 >> 1) & 0x01;

        if ($version === 1 || $layer !== 1 || $bitrateIndex === 0 || $bitrateIndex === 15 || $rateIndex === 3) {
            return null;
        }

        $bitrate = self::BITRATES[$version][$bitrateIndex];
        $sampleRate = self::SAMPLE_RATES[$version][$rateIndex];

        return [
            'version' => match ($version) {
                self::VERSION_1 => '1',
                self::VERSION_2 => '2',
                default => '2.5',
            },
            'bitrate' => $bitrate,
            'sample_rate' => $sampleRate,
            'padding' => $padding,
            'length' => self::frameLength($version === self::VERSION_1, $bitrate, $sampleRate, $padding),
        ];
    }

    /**
     * 144 × bit rate / sample rate + padding for MPEG-1, and 72 × … for
     * MPEG-2 and MPEG-2.5 (bit rate in kbit/s).
     */
    public static function frameLength(bool $mpeg1, int $bitrateKbps, int $sampleRate, int $padding): int
    {
        return intdiv(($mpeg1 ? 144 : 72) * $bitrateKbps * 1000, $sampleRate) + $padding;
    }
}
