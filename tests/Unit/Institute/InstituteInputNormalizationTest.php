<?php

use App\Modules\Institute\Documents\DocumentFilename;
use App\Modules\Institute\Support\EiinNormalizer;
use App\Modules\Institute\Support\InstituteContactNormalizer;

it('normalises EIIN formats without assuming a fixed length', function (string $input, ?string $expected) {
    expect((new EiinNormalizer)->normalize($input))->toBe($expected);
})->with([
    'digits' => ['108345', '108345'],
    'leading zeros kept' => ['000123', '000123'],
    'Bangla digits' => ['১০৮৩৪৫', '108345'],
    'spaces and hyphens' => [' 108-345 ', '108345'],
    'short' => ['12', '12'],
    'letters' => ['10A345', null],
    'empty' => ['', null],
    'too long' => [str_repeat('1', 17), null],
]);

it('normalises institute phone numbers, including landlines', function (string $input, ?string $expected) {
    expect((new InstituteContactNormalizer)->phone($input))->toBe($expected);
})->with([
    'mobile' => ['01711223344', '+8801711223344'],
    'Bangla mobile' => ['০১৭১১-২২৩৩৪৪', '+8801711223344'],
    'Dhaka landline' => ['02-9123456', '+88029123456'],
    'district landline with area code' => ['(0431) 2173 45', '+880431217345'],
    'country code' => ['+880 2 9123456', '+88029123456'],
    'no prefix' => ['9123456', null],
    'too short' => ['0212345', null],
    'letters' => ['02-91234AB', null],
]);

it('normalises institute email addresses without changing the local part', function () {
    $normalizer = new InstituteContactNormalizer;

    expect($normalizer->email(' Office@School.EXAMPLE '))->toBe('Office@school.example')
        ->and($normalizer->email('no-at-sign'))->toBeNull()
        ->and($normalizer->email('two@@example.com'))->toBeNull()
        ->and($normalizer->email('office@localhost'))->toBeNull();
});

it('keeps only a safe display filename with the verified extension', function (string $original, string $extension, string $expected) {
    expect(DocumentFilename::sanitize($original, $extension))->toBe($expected);
})->with([
    'plain' => ['letter.pdf', 'pdf', 'letter.pdf'],
    'path traversal' => ['../../etc/passwd.pdf', 'pdf', 'passwd.pdf'],
    'windows path' => ['C:\\Users\\head\\scan.PNG', 'png', 'scan.png'],
    'bidi override' => ["invoice\u{202E}fdp.exe", 'pdf', 'invoicefdp.pdf'],
    'reserved characters' => ['a<b>:c|d?.jpg', 'jpg', 'a_b_c_d_.jpg'],
    'empty stem' => ['.pdf', 'pdf', 'document.pdf'],
    'Bangla' => ['স্বীকৃতিপত্র.pdf', 'pdf', 'স্বীকৃতিপত্র.pdf'],
]);

it('builds an ASCII fallback filename for download headers', function () {
    expect(DocumentFilename::asciiFallback('স্বীকৃতিপত্র.pdf', 'pdf'))->toMatch('/^[A-Za-z0-9._-]+\.pdf$/')
        ->and(DocumentFilename::asciiFallback('%%%.pdf', 'pdf'))->toBe('document.pdf');
});
