<?php

declare(strict_types=1);

// Builds data/geoip-v4.bin and data/geoip-v6.bin from the CC0 "geo-whois-asn-country" CSVs
// (npm package @ip-location-db/geo-whois-asn-country). Run: php tools/build-geoip.php <folder with the CSVs>
// Record layout: start, end (4 bytes for IPv4, first 8 bytes for IPv6), 2-letter country code; sorted by start.

$source = rtrim($argv[1] ?? '', '/');
foreach (['v4' => 4, 'v6' => 8] as $family => $width) {
    $csv = fopen($source . '/geo-whois-asn-country-ip' . $family . '.csv', 'rb') ?: exit("Missing CSV for IP$family\n");
    $format = $width === 4 ? 'N' : 'J';
    $records = [];
    while (($row = fgetcsv($csv, null, ',', '"', '')) !== false) {
        [$start, $end] = array_map(static fn (string $ip): int => unpack($format, substr((string) inet_pton($ip), 0, $width))[1], [$row[0], $row[1]]);
        $country = strtoupper($row[2]);
        $last = array_key_last($records);
        // Merge into the previous range when the country is the same and nothing lies between them.
        if ($last !== null && $records[$last][2] === $country && $records[$last][1] + 1 >= $start) {
            $records[$last][1] = max($records[$last][1], $end);
            continue;
        }
        $records[] = [$start, $end, $country];
    }
    fclose($csv);
    $out = fopen(dirname(__DIR__) . '/data/geoip-' . $family . '.bin', 'wb');
    foreach ($records as [$start, $end, $country]) {
        fwrite($out, pack($format . $format, $start, $end) . $country);
    }
    fclose($out);
    echo "IP$family: " . count($records) . " ranges\n";
}
