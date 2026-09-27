<?php

use App\Modules\Content\Blocks\BlockSchema;
use App\Modules\Content\Enums\BlockType;
use Tests\TestCase;

/*
| Unit tests of the block schemas (spec §5.6): settings and bodies per
| type, cleaning, limits counted after cleaning, unknown keys, the
| decorative rule and the audio body split. The file opts in to the
| application only for the translated messages; no database is used.
*/

uses(TestCase::class);

/**
 * @return array{0: array<string, mixed>, 1: array<string, list<string>>}
 */
function schemaSettings(BlockType $type, mixed $settings): array
{
    $errors = [];
    $clean = BlockSchema::settings($type, $settings, 'b.settings', $errors);

    return [$clean, $errors];
}

/**
 * @param  array<string, mixed>  $settings
 * @return array{0: array{body: array<string, mixed>, audio_media_id: string|null}, 1: array<string, list<string>>}
 */
function schemaBody(BlockType $type, mixed $body, array $settings = []): array
{
    $errors = [];
    $clean = BlockSchema::body($type, $settings, $body, 'b.bn', $errors);

    return [$clean, $errors];
}

it('accepts only the settings of each type', function (BlockType $type, mixed $settings, array $clean, array $errorKeys) {
    [$result, $errors] = schemaSettings($type, $settings);

    expect($result)->toBe($clean)
        ->and(array_keys($errors))->toBe($errorKeys);
})->with([
    'heading, empty' => [BlockType::Heading, [], [], []],
    'heading, unknown key' => [BlockType::Heading, ['size' => 2], [], ['b.settings.size']],
    'paragraph, a list' => [BlockType::Paragraph, ['x'], [], ['b.settings']],
    'image, decorative' => [BlockType::Image, ['decorative' => true], ['decorative' => true], []],
    'image, not decorative' => [BlockType::Image, ['decorative' => false], ['decorative' => false], []],
    'image, key missing' => [BlockType::Image, [], ['decorative' => false], ['b.settings.decorative']],
    'image, not a boolean' => [BlockType::Image, ['decorative' => 'yes'], ['decorative' => false], ['b.settings.decorative']],
    'callout, each tone' => [BlockType::Callout, ['tone' => 'real_life'], ['tone' => 'real_life'], []],
    'callout, careful' => [BlockType::Callout, ['tone' => 'careful'], ['tone' => 'careful'], []],
    'callout, unknown tone' => [BlockType::Callout, ['tone' => 'warning'], ['tone' => 'tip'], ['b.settings.tone']],
    'callout, no tone' => [BlockType::Callout, [], ['tone' => 'tip'], ['b.settings.tone']],
    'callout, extra key' => [BlockType::Callout, ['tone' => 'tip', 'icon' => 'x'], ['tone' => 'tip'], ['b.settings.icon']],
    'audio, a string' => [BlockType::Audio, 'x', [], ['b.settings']],
]);

it('cleans bodies and drops empty entries', function (BlockType $type, array $body, array $clean) {
    [$result, $errors] = schemaBody($type, $body);

    expect($errors)->toBe([])
        ->and($result['body'])->toBe($clean);
})->with([
    'heading, trimmed' => [BlockType::Heading, ['text' => "  গুণ\u{202E} "], ['text' => 'গুণ']],
    'heading, empty is null' => [BlockType::Heading, ['text' => "  \u{0007} "], ['text' => null]],
    'paragraph, empty spans dropped' => [BlockType::Paragraph, ['spans' => [['text' => 'এক ', 'strong' => false], ['text' => '  ', 'strong' => true], ['text' => 'দুই', 'strong' => true]]], ['spans' => [['text' => 'এক ', 'strong' => false], ['text' => 'দুই', 'strong' => true]]]],
    'paragraph, strong defaults to false' => [BlockType::Paragraph, ['spans' => [['text' => 'এক']]], ['spans' => [['text' => 'এক', 'strong' => false]]]],
    'steps, empty items dropped' => [BlockType::Steps, ['items' => ['এক', '', null, "দুই\r\nতিন"]], ['items' => ['এক', "দুই\nতিন"]]],
    'example, answer optional' => [BlockType::Example, ['problem' => '২ × ৩', 'steps' => []], ['problem' => '২ × ৩', 'steps' => [], 'answer' => null]],
    'image, both optional' => [BlockType::Image, ['alt' => 'ছবি'], ['alt' => 'ছবি', 'caption' => null]],
    'callout' => [BlockType::Callout, ['text' => 'মনে রাখো'], ['text' => 'মনে রাখো']],
]);

it('splits the audio id from the stored audio body', function () {
    [$result, $errors] = schemaBody(BlockType::Audio, ['transcript' => 'শোনো', 'audio_media_id' => '01JABCDEFGHJKMNPQRSTVWXYZ0']);

    expect($errors)->toBe([])
        ->and($result)->toBe(['body' => ['transcript' => 'শোনো'], 'audio_media_id' => '01jabcdefghjkmnpqrstvwxyz0']);

    [, $missing] = schemaBody(BlockType::Audio, ['transcript' => 'শোনো']);
    [, $invalid] = schemaBody(BlockType::Audio, ['transcript' => null, 'audio_media_id' => 'not-a-ulid']);

    expect(array_keys($missing))->toBe(['b.bn.audio_media_id'])
        ->and(array_keys($invalid))->toBe(['b.bn.audio_media_id']);
});

it('refuses unknown keys, wrong shapes and limits counted after cleaning', function (BlockType $type, mixed $body, array $errorKeys, array $settings = []) {
    [, $errors] = schemaBody($type, $body, $settings);

    expect(array_keys($errors))->toBe($errorKeys);
})->with([
    'unknown body key' => [BlockType::Heading, ['text' => 'ক', 'html' => '<b>'], ['b.bn.html']],
    'a list body' => [BlockType::Heading, ['ক'], ['b.bn']],
    'heading over 120' => [BlockType::Heading, ['text' => str_repeat('ক', 121)], ['b.bn.text']],
    'heading of 120 plus spaces' => [BlockType::Heading, ['text' => '   '.str_repeat('ক', 120).'   '], []],
    'heading not a string' => [BlockType::Heading, ['text' => 5], ['b.bn.text']],
    'span over 1000' => [BlockType::Paragraph, ['spans' => [['text' => str_repeat('ক', 1001), 'strong' => false]]], ['b.bn.spans.0.text']],
    'spans over 2000 in total' => [BlockType::Paragraph, ['spans' => array_fill(0, 3, ['text' => str_repeat('ক', 700), 'strong' => false])], ['b.bn.spans']],
    'more than 20 spans' => [BlockType::Paragraph, ['spans' => array_fill(0, 21, ['text' => 'ক', 'strong' => false])], ['b.bn.spans']],
    'span unknown key' => [BlockType::Paragraph, ['spans' => [['text' => 'ক', 'strong' => false, 'italic' => true]]], ['b.bn.spans.0.italic']],
    'span strong not a boolean' => [BlockType::Paragraph, ['spans' => [['text' => 'ক', 'strong' => 'yes']]], ['b.bn.spans.0.strong']],
    'spans not a list' => [BlockType::Paragraph, ['spans' => ['a' => ['text' => 'ক']]], ['b.bn.spans']],
    'more than 10 items' => [BlockType::Steps, ['items' => array_fill(0, 11, 'ধাপ')], ['b.bn.items']],
    'item over 300' => [BlockType::Steps, ['items' => [str_repeat('ক', 301)]], ['b.bn.items.0']],
    'item not a string' => [BlockType::Steps, ['items' => [['ক']]], ['b.bn.items.0']],
    'problem over 500' => [BlockType::Example, ['problem' => str_repeat('ক', 501), 'steps' => []], ['b.bn.problem']],
    'answer over 300' => [BlockType::Example, ['problem' => 'ক', 'steps' => [], 'answer' => str_repeat('ক', 301)], ['b.bn.answer']],
    'example steps over 10' => [BlockType::Example, ['problem' => 'ক', 'steps' => array_fill(0, 11, 'ধাপ')], ['b.bn.steps']],
    'alt over 250' => [BlockType::Image, ['alt' => str_repeat('ক', 251)], ['b.bn.alt'], ['decorative' => false]],
    'caption over 250' => [BlockType::Image, ['alt' => 'ক', 'caption' => str_repeat('ক', 251)], ['b.bn.caption'], ['decorative' => false]],
    'alt on a decorative image' => [BlockType::Image, ['alt' => 'ক', 'caption' => null], ['b.bn.alt'], ['decorative' => true]],
    'empty alt on a decorative image' => [BlockType::Image, ['alt' => '  ', 'caption' => 'ক'], [], ['decorative' => true]],
    'transcript over 3000' => [BlockType::Audio, ['transcript' => str_repeat('ক', 3001), 'audio_media_id' => '01jabcdefghjkmnpqrstvwxyz0'], ['b.bn.transcript']],
    'callout over 500' => [BlockType::Callout, ['text' => str_repeat('ক', 501)], ['b.bn.text'], ['tone' => 'tip']],
    'audio unknown key' => [BlockType::Audio, ['transcript' => 'ক', 'audio_media_id' => '01jabcdefghjkmnpqrstvwxyz0', 'url' => 'x'], ['b.bn.url']],
]);

it('keeps one space between spans so words never join', function () {
    [$result] = schemaBody(BlockType::Paragraph, ['spans' => [['text' => 'গুণ মানে ', 'strong' => false], ['text' => ' বারবার যোগ ', 'strong' => true]]]);

    expect($result['body']['spans'])->toBe([['text' => 'গুণ মানে ', 'strong' => false], ['text' => ' বারবার যোগ', 'strong' => true]]);
});

it('reports what a stored body lacks at submit', function (BlockType $type, ?array $body, ?string $code, array $settings = []) {
    expect(BlockSchema::missing($type, $settings, $body))->toBe($code);
})->with([
    'heading with text' => [BlockType::Heading, ['text' => 'ক'], null],
    'heading without text' => [BlockType::Heading, ['text' => null], 'block_text_missing'],
    'no body' => [BlockType::Callout, null, 'block_text_missing', ['tone' => 'tip']],
    'paragraph without spans' => [BlockType::Paragraph, ['spans' => []], 'block_text_missing'],
    'paragraph with a span' => [BlockType::Paragraph, ['spans' => [['text' => 'ক', 'strong' => false]]], null],
    'steps without items' => [BlockType::Steps, ['items' => []], 'block_text_missing'],
    'example without a problem' => [BlockType::Example, ['problem' => null, 'steps' => ['ক'], 'answer' => 'খ'], 'block_text_missing'],
    'image without alt' => [BlockType::Image, ['alt' => null, 'caption' => 'ক'], 'alt_missing', ['decorative' => false]],
    'decorative image without alt' => [BlockType::Image, ['alt' => null, 'caption' => null], null, ['decorative' => true]],
    'audio without transcript' => [BlockType::Audio, ['transcript' => null], 'transcript_missing'],
    'audio with transcript' => [BlockType::Audio, ['transcript' => 'ক'], null],
]);

it('gives every type an empty stored body', function (BlockType $type) {
    expect(BlockSchema::emptyBody($type))->toBeArray()
        ->and(array_keys(BlockSchema::emptyBody($type)))->toBe(array_values(array_diff(BlockSchema::BODY_KEYS[$type->value], ['audio_media_id'])));
})->with(BlockType::cases());
