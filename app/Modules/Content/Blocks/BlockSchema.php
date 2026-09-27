<?php

namespace App\Modules\Content\Blocks;

use App\Modules\Content\Enums\BlockType;
use App\Modules\Content\Enums\CalloutTone;
use App\Support\Text\PlainText;

/**
 * The seven structured block types (spec §5.6, D-135). Settings are shared
 * by both languages; the body is per language. Text is plain text only,
 * cleaned with PlainText (empty text becomes null, empty list entries and
 * spans are dropped) and limits are counted after cleaning. Unknown keys
 * are refused. For audio, the API body carries `audio_media_id`; it is
 * returned separately so that the stored body is `{transcript}` only.
 *
 * Validation methods add messages to $errors keyed by the full field path
 * (for example `variants.primary.3.translations.bn.alt`) and return the
 * cleaned value.
 */
final class BlockSchema
{
    /** @var array<string, list<string>> body keys by type */
    public const BODY_KEYS = [
        'heading' => ['text'],
        'paragraph' => ['spans'],
        'steps' => ['items'],
        'example' => ['problem', 'steps', 'answer'],
        'image' => ['alt', 'caption'],
        'audio' => ['transcript', 'audio_media_id'],
        'callout' => ['text'],
    ];

    public const HEADING_MAX = 120;

    public const SPANS_MAX = 20;

    public const SPAN_MAX = 1000;

    public const PARAGRAPH_MAX = 2000;

    public const ITEMS_MAX = 10;

    public const ITEM_MAX = 300;

    public const PROBLEM_MAX = 500;

    public const ANSWER_MAX = 300;

    public const ALT_MAX = 250;

    public const CAPTION_MAX = 250;

    public const TRANSCRIPT_MAX = 3000;

    public const CALLOUT_MAX = 500;

    /**
     * The cleaned settings map of a block (an empty map for types without
     * settings).
     *
     * @param  array<string, list<string>>  $errors
     * @return array<string, mixed>
     */
    public static function settings(BlockType $type, mixed $settings, string $path, array &$errors): array
    {
        if (! is_array($settings) || ($settings !== [] && array_is_list($settings))) {
            $errors[$path][] = self::message('array', 'settings');

            return [];
        }

        $allowed = match ($type) {
            BlockType::Image => ['decorative'],
            BlockType::Callout => ['tone'],
            default => [],
        };

        self::unknownKeys($settings, $allowed, $path, $errors);

        if ($type === BlockType::Image) {
            if (! array_key_exists('decorative', $settings)) {
                $errors[$path.'.decorative'][] = self::message('required', 'decorative');

                return ['decorative' => false];
            }

            if (! is_bool($settings['decorative'])) {
                $errors[$path.'.decorative'][] = self::message('boolean', 'decorative');

                return ['decorative' => false];
            }

            return ['decorative' => $settings['decorative']];
        }

        if ($type === BlockType::Callout) {
            $tone = is_string($settings['tone'] ?? null) ? CalloutTone::tryFrom($settings['tone']) : null;

            if ($tone === null) {
                $errors[$path.'.tone'][] = self::message(array_key_exists('tone', $settings) ? 'in' : 'required', 'tone');

                return ['tone' => CalloutTone::Tip->value];
            }

            return ['tone' => $tone->value];
        }

        return [];
    }

    /**
     * The cleaned body of one language, split into the stored body and the
     * audio media id (audio only).
     *
     * @param  array<string, mixed>  $settings  the cleaned settings of the block
     * @param  array<string, list<string>>  $errors
     * @return array{body: array<string, mixed>, audio_media_id: string|null}
     */
    public static function body(BlockType $type, array $settings, mixed $body, string $path, array &$errors): array
    {
        if (! is_array($body) || ($body !== [] && array_is_list($body))) {
            $errors[$path][] = self::message('array', 'translations');

            return ['body' => self::emptyBody($type), 'audio_media_id' => null];
        }

        self::unknownKeys($body, self::BODY_KEYS[$type->value], $path, $errors);
        $audio = null;

        $clean = match ($type) {
            BlockType::Heading => ['text' => self::text($body, 'text', self::HEADING_MAX, $path, $errors)],
            BlockType::Paragraph => ['spans' => self::spans($body, $path, $errors)],
            BlockType::Steps => ['items' => self::list($body, 'items', $path, $errors)],
            BlockType::Example => [
                'problem' => self::text($body, 'problem', self::PROBLEM_MAX, $path, $errors),
                'steps' => self::list($body, 'steps', $path, $errors),
                'answer' => self::text($body, 'answer', self::ANSWER_MAX, $path, $errors),
            ],
            BlockType::Image => [
                'alt' => self::text($body, 'alt', self::ALT_MAX, $path, $errors),
                'caption' => self::text($body, 'caption', self::CAPTION_MAX, $path, $errors),
            ],
            BlockType::Audio => ['transcript' => self::text($body, 'transcript', self::TRANSCRIPT_MAX, $path, $errors)],
            BlockType::Callout => ['text' => self::text($body, 'text', self::CALLOUT_MAX, $path, $errors)],
        };

        if ($type === BlockType::Image && ($settings['decorative'] ?? false) === true && $clean['alt'] !== null) {
            $errors[$path.'.alt'][] = (string) __('content.validation.decorative_alt');
        }

        if ($type === BlockType::Audio) {
            $id = $body['audio_media_id'] ?? null;

            if (! is_string($id) || $id === '') {
                $errors[$path.'.audio_media_id'][] = self::message('required', 'audio_media_id');
            } elseif (preg_match('/^[0-9a-hjkmnp-tv-z]{26}$/i', $id) !== 1) {
                $errors[$path.'.audio_media_id'][] = self::message('ulid', 'audio_media_id');
            } else {
                $audio = strtolower($id);
            }
        }

        return ['body' => $clean, 'audio_media_id' => $audio];
    }

    /**
     * An empty stored body of a type.
     *
     * @return array<string, mixed>
     */
    public static function emptyBody(BlockType $type): array
    {
        return match ($type) {
            BlockType::Heading, BlockType::Callout => ['text' => null],
            BlockType::Paragraph => ['spans' => []],
            BlockType::Steps => ['items' => []],
            BlockType::Example => ['problem' => null, 'steps' => [], 'answer' => null],
            BlockType::Image => ['alt' => null, 'caption' => null],
            BlockType::Audio => ['transcript' => null],
        };
    }

    /**
     * Whether a block needs any text at submit: every type does, except a
     * decorative image.
     *
     * @param  array<string, mixed>  $settings
     */
    public static function requiresText(BlockType $type, array $settings): bool
    {
        return ! ($type === BlockType::Image && ($settings['decorative'] ?? false) === true);
    }

    /**
     * What a stored body of a non-audio block lacks at submit, as a problem
     * code (`block_text_missing` or `alt_missing`), or null when complete.
     * A missing body counts as empty.
     *
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>|null  $body
     */
    public static function missing(BlockType $type, array $settings, ?array $body): ?string
    {
        $body ??= self::emptyBody($type);
        $filled = fn (string $key): bool => is_string($body[$key] ?? null) && $body[$key] !== '';

        return match ($type) {
            BlockType::Heading, BlockType::Callout => $filled('text') ? null : 'block_text_missing',
            BlockType::Paragraph => self::nonEmptySpans($body) > 0 ? null : 'block_text_missing',
            BlockType::Steps => count(self::strings($body['items'] ?? [])) > 0 ? null : 'block_text_missing',
            BlockType::Example => $filled('problem') ? null : 'block_text_missing',
            BlockType::Image => ! self::requiresText($type, $settings) || $filled('alt') ? null : 'alt_missing',
            BlockType::Audio => $filled('transcript') ? null : 'transcript_missing',
        };
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private static function nonEmptySpans(array $body): int
    {
        $spans = is_array($body['spans'] ?? null) ? $body['spans'] : [];

        return count(array_filter($spans, fn (mixed $span): bool => is_array($span) && is_string($span['text'] ?? null) && $span['text'] !== ''));
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $list): array
    {
        return is_array($list) ? array_values(array_filter($list, fn (mixed $item): bool => is_string($item) && $item !== '')) : [];
    }

    /**
     * @param  array<string, mixed>  $body
     * @param  array<string, list<string>>  $errors
     */
    private static function text(array $body, string $key, int $max, string $path, array &$errors): ?string
    {
        $value = $body[$key] ?? null;

        if ($value === null) {
            return null;
        }

        if (! is_string($value)) {
            $errors[$path.'.'.$key][] = self::message('string', $key);

            return null;
        }

        $clean = PlainText::cleanOrNull($value);

        if ($clean !== null && mb_strlen($clean) > $max) {
            $errors[$path.'.'.$key][] = self::message('max.string', $key, ['max' => $max]);
        }

        return $clean;
    }

    /**
     * A list of short texts (steps items, example steps): empty entries are
     * dropped; at most ITEMS_MAX remain, each at most ITEM_MAX characters.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, list<string>>  $errors
     * @return list<string>
     */
    private static function list(array $body, string $key, string $path, array &$errors): array
    {
        $value = $body[$key] ?? [];

        if (! is_array($value) || ! array_is_list($value)) {
            $errors[$path.'.'.$key][] = self::message('list', $key);

            return [];
        }

        $items = [];

        foreach ($value as $index => $item) {
            if ($item === null) {
                continue;
            }

            if (! is_string($item)) {
                $errors[$path.'.'.$key.'.'.$index][] = self::message('string', $key);

                continue;
            }

            $clean = PlainText::cleanOrNull($item);

            if ($clean === null) {
                continue;
            }

            if (mb_strlen($clean) > self::ITEM_MAX) {
                $errors[$path.'.'.$key.'.'.$index][] = self::message('max.string', $key, ['max' => self::ITEM_MAX]);
            }

            $items[] = $clean;
        }

        if (count($items) > self::ITEMS_MAX) {
            $errors[$path.'.'.$key][] = self::message('max.array', $key, ['max' => self::ITEMS_MAX]);
        }

        return $items;
    }

    /**
     * Paragraph spans: {text, strong} each; spans left empty after cleaning
     * are dropped; at most SPANS_MAX remain, each at most SPAN_MAX
     * characters and PARAGRAPH_MAX in total.
     *
     * @param  array<string, mixed>  $body
     * @param  array<string, list<string>>  $errors
     * @return list<array{text: string, strong: bool}>
     */
    private static function spans(array $body, string $path, array &$errors): array
    {
        $value = $body['spans'] ?? [];

        if (! is_array($value) || ! array_is_list($value)) {
            $errors[$path.'.spans'][] = self::message('list', 'spans');

            return [];
        }

        $spans = [];
        $total = 0;

        foreach ($value as $index => $span) {
            $spanPath = $path.'.spans.'.$index;

            if (! is_array($span) || ($span !== [] && array_is_list($span))) {
                $errors[$spanPath][] = self::message('array', 'spans');

                continue;
            }

            self::unknownKeys($span, ['text', 'strong'], $spanPath, $errors);
            $strong = $span['strong'] ?? false;

            if (! is_bool($strong)) {
                $errors[$spanPath.'.strong'][] = self::message('boolean', 'strong');
                $strong = false;
            }

            $text = self::text($span, 'text', self::SPAN_MAX, $spanPath, $errors);

            if ($text === null) {
                continue;
            }

            // Spans are rendered back to back, so one space at either end of
            // a span is kept: trimming would join the words of two spans.
            $raw = (string) $span['text'];
            $text = (preg_match('/^[\s\p{Z}]/u', $raw) === 1 && $index > 0 ? ' ' : '')
                .$text
                .(preg_match('/[\s\p{Z}]$/u', $raw) === 1 && $index < count($value) - 1 ? ' ' : '');

            $total += mb_strlen($text);
            $spans[] = ['text' => $text, 'strong' => $strong];
        }

        if (count($spans) > self::SPANS_MAX) {
            $errors[$path.'.spans'][] = self::message('max.array', 'spans', ['max' => self::SPANS_MAX]);
        }

        if ($total > self::PARAGRAPH_MAX) {
            $errors[$path.'.spans'][] = (string) __('content.validation.paragraph_too_long', ['max' => self::PARAGRAPH_MAX]);
        }

        return $spans;
    }

    /**
     * @param  array<array-key, mixed>  $map
     * @param  list<string>  $allowed
     * @param  array<string, list<string>>  $errors
     */
    private static function unknownKeys(array $map, array $allowed, string $path, array &$errors): void
    {
        foreach (array_keys($map) as $key) {
            if (! in_array($key, $allowed, true)) {
                $errors[$path.'.'.$key][] = (string) __('content.validation.unknown_key');
            }
        }
    }

    /**
     * @param  array<string, mixed>  $replace
     */
    public static function message(string $rule, string $field, array $replace = []): string
    {
        return (string) __('validation.'.$rule, ['attribute' => self::attribute($field), ...$replace]);
    }

    /**
     * The display name of a field (the field itself when it has none).
     */
    public static function attribute(string $field): string
    {
        $key = 'content.fields.'.$field;
        $name = __($key);

        return $name === $key ? $field : (string) $name;
    }
}
