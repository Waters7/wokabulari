<?php

use App\Support\Phone;

test('nomor HP dinormalisasi ke format 62', function (?string $input, ?string $expected) {
    expect(Phone::normalize($input))->toBe($expected);
})->with([
    'awalan 0' => ['0812-3456-7890', '6281234567890'],
    'awalan 8' => ['81234567890', '6281234567890'],
    'sudah 62 dengan +' => ['+62 812 3456 7890', '6281234567890'],
    'kosong' => ['', null],
    'null' => [null, null],
    'tanpa angka' => ['abc', null],
]);

test('nomor HP ditampilkan ramah dan dibuat tautan telepon', function () {
    expect(Phone::display('6281234567890'))->toBe('0812-3456-7890')
        ->and(Phone::display(null))->toBe('–')
        ->and(Phone::telLink('6281234567890'))->toBe('tel:+6281234567890')
        ->and(Phone::telLink(null))->toBeNull();
});
