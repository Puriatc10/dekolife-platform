<?php

declare(strict_types=1);

use App\Shared\PersianText;

it('folds the Arabic letter forms Persian writes differently', function (): void {
    expect(PersianText::normalize('كتاب يادگاري'))->toBe('کتاب یادگاری')
        ->and(PersianText::normalize('مصطفى'))->toBe('مصطفی');
});

it('folds every digit set to ASCII', function (string $input, string $expected): void {
    expect(PersianText::normalize($input))->toBe($expected);
})->with([
    'persian' => ['۱۲۳۴۵۶۷۸۹۰', '1234567890'],
    'arabic-indic' => ['١٢٣٤٥٦٧٨٩٠', '1234567890'],
    'mixed' => ['مدل ۱۲۳ / ٤٥٦', 'مدل 123 / 456'],
]);

it('removes ZWNJ, ZWJ and tatweel', function (): void {
    expect(PersianText::normalize('نیمه‌صنعتی'))->toBe('نیمهصنعتی')
        ->and(PersianText::normalize('کتـــاب'))->toBe('کتاب')
        ->and(PersianText::normalize('می‌رود'))->toBe('میرود');
});

it('collapses whitespace, trims and lowercases', function (): void {
    expect(PersianText::normalize('  SKU-ABC   DEF  '))->toBe('sku-abc def')
        ->and(PersianText::normalize(null))->toBe('')
        ->and(PersianText::normalize(''))->toBe('');
});
