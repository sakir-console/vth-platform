<?php

use App\Support\Text\PlainText;

/*
| Pure unit tests of the Phase 3 text cleaning (spec §5.7).
*/

it('normalises to NFC', function () {
    // "e" + combining acute accent → "é".
    expect(PlainText::clean("caf\u{0065}\u{0301}"))->toBe("caf\u{00E9}");
});

it('turns CRLF and CR into LF', function () {
    expect(PlainText::clean("এক\r\nদুই\rতিন"))->toBe("এক\nদুই\nতিন");
});

it('strips control characters except LF, and bidi controls', function () {
    expect(PlainText::clean("a\u{0000}b\tc\u{0007}\nd\u{001B}"))->toBe("abc\nd")
        ->and(PlainText::clean("x\u{202A}y\u{202B}\u{202C}\u{202D}\u{202E}z"))->toBe('xyz')
        ->and(PlainText::clean("\u{2066}ধ\u{2067}\u{2068}\u{2069}"))->toBe('ধ');
});

it('keeps Bangla vowel signs, virama and joiners', function () {
    expect(PlainText::clean('অনুশীলনী ৩ ক্ষ'))->toBe('অনুশীলনী ৩ ক্ষ')
        ->and(PlainText::clean("র\u{200D}্য"))->toBe("র\u{200D}্য");
});

it('trims and collapses more than two blank lines', function () {
    expect(PlainText::clean("  \n হ্যালো \n"))->toBe('হ্যালো')
        ->and(PlainText::clean("a\n\n\n\n\n\nb"))->toBe("a\n\n\nb")
        ->and(PlainText::clean("a\n\n\nb"))->toBe("a\n\n\nb")
        ->and(PlainText::clean("a\n \n  \n \n \nb"))->toBe("a\n\n\nb")
        ->and(PlainText::clean("a\n\nb"))->toBe("a\n\nb");
});

it('turns text that is empty after cleaning into null', function () {
    expect(PlainText::cleanOrNull(" \u{202E}\t "))->toBeNull()
        ->and(PlainText::cleanOrNull(null))->toBeNull()
        ->and(PlainText::cleanOrNull(' ক '))->toBe('ক');
});

it('keeps markup as plain text', function () {
    expect(PlainText::clean('<script>alert(1)</script>'))->toBe('<script>alert(1)</script>');
});
