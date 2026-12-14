<?php

namespace App\Services;

use App\Models\Activity;

/** Declared activity finances; never mixed with validated accounting entries. */
final class ActivityReview
{
    public static function cents(string|int|float $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '');

        return (int) $whole * 100 + (int) str_pad(substr($fraction, 0, 2), 2, '0');
    }

    public static function decimal(int $cents): string
    {
        return ($cents < 0 ? '-' : '').sprintf('%d.%02d', intdiv(abs($cents), 100), abs($cents) % 100);
    }

    public static function receipts(Activity $activity): int
    {
        return collect($activity->review_data['items'] ?? [])->where('kind', 'receipt')
            ->sum(fn ($item) => self::cents($item['amount']));
    }
}
