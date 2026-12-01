<?php

namespace App\Support;

use Brick\Math\BigInteger;

/**
 * Money as whole cents, so that sums and splits are exact.
 */
class Money
{
    public static function cents(string|int|float|null $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    /**
     * The decimal text ("1234.50") of an amount in cents.
     */
    public static function decimal(int $cents): string
    {
        return sprintf('%s%d.%02d', $cents < 0 ? '-' : '', intdiv(abs($cents), 100), abs($cents) % 100);
    }

    /**
     * An amount in cents made a whole number of the currency: 'nearest' (halves go up), 'down', or 'none'.
     */
    public static function roundToWhole(int $cents, string $mode): int
    {
        return match ($mode) {
            'nearest' => intdiv($cents + 50, 100) * 100,
            'down' => intdiv($cents, 100) * 100,
            default => $cents,
        };
    }

    /**
     * A percentage of an amount in cents, rounded down.
     */
    public static function percentage(int $cents, string|int|float $percentage): int
    {
        return BigInteger::of($cents)->multipliedBy((int) round((float) $percentage * 100))->quotient(10000)->toInt();
    }

    /**
     * Like allocate(), but every part is rounded down and the cents left over are given to nobody.
     *
     * @param  array<int|string, int>  $weights
     * @return array<int|string, int>
     */
    public static function allocateRoundingDown(int $total, array $weights): array
    {
        $sum = array_sum($weights);

        return array_map(fn (int $weight): int => $sum <= 0 ? 0 : BigInteger::of($total)->multipliedBy($weight)->quotient($sum)->toInt(), $weights);
    }

    /**
     * Split a total in proportion to the weights. The cents left over after rounding down go one each to the largest remainders,
     * ties going to the one listed first, so the parts always add up to the total. All parts are zero when the weights are.
     *
     * @param  array<int|string, int>  $weights  never negative
     * @return array<int|string, int>
     */
    public static function allocate(int $total, array $weights): array
    {
        $sum = array_sum($weights);
        $parts = array_map(fn (): int => 0, $weights);

        if ($sum <= 0) {
            return $parts;
        }

        $remainders = [];

        foreach ($weights as $key => $weight) {
            // The product of two amounts in cents can be larger than a PHP integer.
            [$part, $remainder] = BigInteger::of($total)->multipliedBy($weight)->quotientAndRemainder($sum);
            $parts[$key] = $part->toInt();
            $remainders[$key] = $remainder->toInt();
        }

        // Sorting is stable, so equal remainders keep their listed order.
        arsort($remainders);

        foreach (array_slice(array_keys($remainders), 0, $total - array_sum($parts)) as $key) {
            $parts[$key]++;
        }

        return $parts;
    }
}
