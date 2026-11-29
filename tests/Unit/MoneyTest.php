<?php

use App\Support\Money;

test('a split gives the cents left over to the largest remainders and adds up to the total', function () {
    // 100 cents by 1:1:1:4 is 14.28 each for the first three and 57.14 for the last.
    expect(Money::allocate(100, ['a' => 1, 'b' => 1, 'c' => 1, 'd' => 4]))->toBe(['a' => 15, 'b' => 14, 'c' => 14, 'd' => 57]);
});

test('equal remainders go to the one listed first', function () {
    expect(Money::allocate(101, [7 => 1, 3 => 1, 5 => 1]))->toBe([7 => 34, 3 => 34, 5 => 33]);
});

test('nothing is split when there is no weight', function () {
    expect(Money::allocate(500, [1 => 0, 2 => 0]))->toBe([1 => 0, 2 => 0]);
});

test('amounts too large to multiply as integers are still split exactly', function () {
    expect(Money::allocate(900_000_000_000, [1 => 200_000_000_000, 2 => 100_000_000_000]))->toBe([1 => 600_000_000_000, 2 => 300_000_000_000]);
});

test('amounts convert to and from cents without losing any', function () {
    expect(Money::cents('0.29'))->toBe(29)
        ->and(Money::cents(1234.5))->toBe(123450)
        ->and(Money::decimal(123405))->toBe('1234.05')
        ->and(Money::decimal(-5))->toBe('-0.05');
});
