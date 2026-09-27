<?php

use App\Support\Hashing\CanonicalJson;

/*
| Pure unit tests of the canonical document hash (spec §5.8).
*/

it('sorts object keys recursively and keeps list order', function () {
    expect(CanonicalJson::encode(['b' => 1, 'a' => ['z' => [3, 1, 2], 'y' => null]]))
        ->toBe('{"a":{"y":null,"z":[3,1,2]},"b":1}');
});

it('sorts keys as strings', function () {
    expect(CanonicalJson::encode(['b' => 1, '10' => 2, '9' => 3, 'a' => 4]))->toBe('{"10":2,"9":3,"a":4,"b":1}');
});

it('keeps Unicode and slashes unescaped', function () {
    expect(CanonicalJson::encode(['title' => 'গণিত / ১']))->toBe('{"title":"গণিত / ১"}');
});

it('hashes equal documents equally, whatever order their maps were built in', function () {
    $first = CanonicalJson::hash(['schema' => 'x', 'chapters' => [['number' => 1, 'title' => ['bn' => 'ক', 'en' => null]]]]);
    $second = CanonicalJson::hash(['chapters' => [['title' => ['en' => null, 'bn' => 'ক'], 'number' => 1]], 'schema' => 'x']);

    expect($first)->toBe($second)
        ->and($first)->toMatch('/^[0-9a-f]{64}$/')
        ->and($first)->toBe(hash('sha256', '{"chapters":[{"number":1,"title":{"bn":"ক","en":null}}],"schema":"x"}'));
});

it('changes the hash when list order changes', function () {
    expect(CanonicalJson::hash(['items' => [1, 2]]))->not->toBe(CanonicalJson::hash(['items' => [2, 1]]));
});
