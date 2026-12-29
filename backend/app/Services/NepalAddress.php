<?php

namespace App\Services;

/** Province → District → Local level → Ward reference data (753 local levels). */
class NepalAddress
{
    /** @var array<string, array{0:string,1:string,2:string,3:string,4:int}>|null keyed by local code */
    private static ?array $units = null;

    private static function units(): array
    {
        if (self::$units === null) {
            self::$units = [];
            foreach (json_decode(file_get_contents(resource_path('data/nepal-address.json')), true) as $u) {
                self::$units[(string) $u[3]] = $u;
            }
        }

        return self::$units;
    }

    /** Validates a full address selection; returns an error message or null. */
    public static function validate(?string $province, ?string $district, ?string $localCode, ?int $ward): ?string
    {
        if (! $localCode) {
            return 'Select the local level.';
        }
        $unit = self::units()[$localCode] ?? null;
        if (! $unit) {
            return 'Unknown local level.';
        }
        if ($province !== $unit[0] || $district !== $unit[1]) {
            return 'Province, district and local level do not match.';
        }
        if (! $ward || $ward < 1 || $ward > (int) $unit[4]) {
            return 'Select a valid ward for this local level.';
        }

        return null;
    }

    public static function format(?string $localCode, ?int $ward, ?string $tole): string
    {
        $unit = $localCode ? (self::units()[$localCode] ?? null) : null;
        if (! $unit) {
            return '';
        }
        $parts = [$unit[2] . ($ward ? '-' . $ward : ''), $unit[1], $unit[0] . ' प्रदेश'];
        if ($tole) {
            array_unshift($parts, $tole);
        }

        return implode(', ', $parts);
    }
}
