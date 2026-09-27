<?php

use App\Modules\Curriculum\Support\ExerciseLabel;

/*
| Pure unit tests of exercise label normalisation (spec §5.7).
*/

it('normalises Bengali digits and whitespace', function (string $input, string $expected) {
    expect(ExerciseLabel::normalize($input))->toBe($expected);
})->with([
    'a Bengali digit' => ['৩', '3'],
    'Bangla with vowel signs and a digit' => ['অনুশীলনী ৩', 'অনুশীলনী 3'],
    'runs of whitespace' => ["  ১২  \t ক  ", '12 ক'],
    'allowed punctuation' => ['2.3 (ক) - 4/5', '2.3 (ক) - 4/5'],
    'English letters' => ['Exercise 3a', 'Exercise 3a'],
    'bidi controls dropped' => ["\u{202E}৭", '7'],
    'no-break space' => ["৩\u{00A0}ক", '3 ক'],
]);

it('refuses empty, too long and disallowed labels', function (string $input) {
    expect(ExerciseLabel::normalize($input))->toBeNull();
})->with([
    'empty' => [''],
    'spaces only' => ['   '],
    'markup' => ['3<script>'],
    'a colon' => ['3:4'],
    'an emoji' => ["3 \u{1F600}"],
    'too long' => [str_repeat('ক', 25)],
]);

it('keeps a 24-character label', function () {
    expect(ExerciseLabel::normalize(str_repeat('ক', 24)))->toBe(str_repeat('ক', 24));
});
