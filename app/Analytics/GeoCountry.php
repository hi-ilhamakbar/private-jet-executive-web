<?php

declare(strict_types=1);

namespace App\Analytics;

/**
 * Offline IP-to-country lookup on the files built by tools/build-geoip.php.
 * The IP never leaves the server and is not stored; only the country code is kept.
 */
final class GeoCountry
{
    public static function lookup(string $ip): ?string
    {
        // The source data labels some private ranges (e.g. 192.168.0.0/16) with a country, so skip private and reserved addresses.
        $packed = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false ? @inet_pton($ip) : false;
        if ($packed === false) {
            return null;
        }

        $width = strlen($packed) === 16 ? 8 : 4;
        $file = dirname(__DIR__, 2) . '/data/geoip-' . ($width === 8 ? 'v6' : 'v4') . '.bin';
        $handle = @fopen($file, 'rb');
        if ($handle === false) {
            return null;
        }

        $key = substr($packed, 0, $width);
        $size = 2 * $width + 2;
        [$low, $high, $match] = [0, intdiv((int) filesize($file), $size) - 1, null];
        // Binary search for the last range starting at or before the address.
        while ($low <= $high) {
            $middle = intdiv($low + $high, 2);
            fseek($handle, $middle * $size);
            $record = (string) fread($handle, $size);
            if (strcmp(substr($record, 0, $width), $key) <= 0) {
                [$match, $low] = [$record, $middle + 1];
            } else {
                $high = $middle - 1;
            }
        }
        fclose($handle);

        return $match !== null && strcmp($key, substr($match, $width, $width)) <= 0 ? substr($match, 2 * $width, 2) : null;
    }

    public static function name(string $code): string
    {
        if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            return 'Unknown';
        }
        $name = class_exists(\Locale::class) ? \Locale::getDisplayRegion('-' . $code, 'en') : '';
        return $name !== '' && $name !== $code ? $name . ' (' . $code . ')' : $code;
    }
}
