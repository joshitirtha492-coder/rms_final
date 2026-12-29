<?php

namespace App\Services;

/**
 * Bikram Sambat <-> Gregorian conversion (BS 1970–2095), same table as the original system.
 * Anchor: 1970-01-01 BS = 1913-04-14 AD.
 */
class BsDate
{
    private const ANCHOR_AD = '1913-04-14';
    private const FIRST_YEAR = 1970;

    /** @var array<int, int[]>|null */
    private static ?array $map = null;

    private static function map(): array
    {
        return self::$map ??= array_map(
            fn ($months) => array_map('intval', $months),
            json_decode(file_get_contents(resource_path('data/bs-calendar.json')), true)
        );
    }

    public static function toAd(string $bs): ?string
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($bs), $m)) {
            return null;
        }
        [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        $map = self::map();
        if (! isset($map[$y]) || $mo < 1 || $mo > 12 || $d < 1 || $d > $map[$y][$mo - 1]) {
            return null;
        }
        $days = 0;
        for ($i = self::FIRST_YEAR; $i < $y; $i++) {
            $days += array_sum($map[$i]);
        }
        for ($i = 0; $i < $mo - 1; $i++) {
            $days += $map[$y][$i];
        }
        $days += $d - 1;

        return (new \DateTimeImmutable(self::ANCHOR_AD))->modify("+{$days} days")->format('Y-m-d');
    }

    public static function fromAd(string|\DateTimeInterface|null $ad): ?string
    {
        if ($ad === null || $ad === '') {
            return null;
        }
        $date = $ad instanceof \DateTimeInterface
            ? \DateTimeImmutable::createFromInterface($ad)->setTime(0, 0)
            : \DateTimeImmutable::createFromFormat('!Y-m-d', substr((string) $ad, 0, 10));
        if (! $date) {
            return null;
        }
        $diff = (int) (new \DateTimeImmutable(self::ANCHOR_AD))->diff($date)->format('%r%a');
        if ($diff < 0) {
            return null;
        }
        foreach (self::map() as $year => $months) {
            $total = array_sum($months);
            if ($diff >= $total) {
                $diff -= $total;
                continue;
            }
            foreach ($months as $idx => $days) {
                if ($diff < $days) {
                    return sprintf('%04d-%02d-%02d', $year, $idx + 1, $diff + 1);
                }
                $diff -= $days;
            }
        }

        return null;
    }

    /** Nepali fiscal year (starts 1 Shrawan = month 4), e.g. "2083-84" for any AD date. */
    public static function fiscalYear(string|\DateTimeInterface|null $ad = null): string
    {
        $bs = self::fromAd($ad ?? now()) ?? '2083-01-01';
        [$y, $m] = array_map('intval', explode('-', $bs));
        $start = $m >= 4 ? $y : $y - 1;

        return $start . '-' . substr((string) ($start + 1), -2);
    }
}
