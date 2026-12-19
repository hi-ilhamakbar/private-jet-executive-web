<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Core\Environment;
use PDO;

/**
 * Cookieless visitor statistics. Stores the page name, referring site, device type and country,
 * plus an anonymous visitor ID that changes every day; never the IP or a cookie. Rows older than 90 days are deleted.
 */
final class PageViews
{
    public function __construct(private PDO $database) {}

    public function record(string $path): void
    {
        $agent = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if ($agent === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|curl|wget|python|headless/i', $agent)) {
            return;
        }

        $referrer = parse_url((string) ($_SERVER['HTTP_REFERER'] ?? ''), PHP_URL_HOST);
        $ownHost = (string) ($_SERVER['HTTP_HOST'] ?? '');
        $referrer = is_string($referrer) && $referrer !== '' && strcasecmp($referrer, $ownHost) !== 0 ? mb_substr(strtolower($referrer), 0, 190) : null;
        $today = date('Y-m-d');
        // A daily-changing secret salt: the same visitor counts once per day but cannot be followed across days or traced back to an IP.
        $visitor = hash('sha256', $today . '|' . Environment::get('ADMIN_PASSWORD_HASH') . '|' . ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . $agent);

        $this->database->prepare('INSERT INTO page_views (viewed_on, path, referrer_host, device, country, visitor_hash) VALUES (:day, :path, :referrer, :device, :country, :visitor)')
            ->execute([
                'day' => $today,
                'path' => mb_substr($path, 0, 190),
                'referrer' => $referrer,
                'device' => preg_match('/Mobi|Android|iPhone|iPad/i', $agent) ? 'mobile' : 'desktop',
                'country' => GeoCountry::lookup((string) ($_SERVER['REMOTE_ADDR'] ?? '')),
                'visitor' => $visitor,
            ]);

        if (random_int(1, 100) === 1) {
            $this->database->prepare('DELETE FROM page_views WHERE viewed_on < :cutoff')->execute(['cutoff' => date('Y-m-d', strtotime('-90 days'))]);
        }
    }

    /** @return array{totals: array<string, mixed>, daily: list<array<string, mixed>>, pages: list<array<string, mixed>>, countries: list<array<string, mixed>>, referrers: list<array<string, mixed>>, devices: list<array<string, mixed>>} */
    public function summary(int $days): array
    {
        $since = ['since' => date('Y-m-d', strtotime('-' . ($days - 1) . ' days'))];
        $query = function (string $sql) use ($since): array {
            $statement = $this->database->prepare($sql);
            $statement->execute($since);
            return $statement->fetchAll();
        };

        return [
            'totals' => $query('SELECT COUNT(*) AS views, COUNT(DISTINCT viewed_on, visitor_hash) AS visitors FROM page_views WHERE viewed_on >= :since')[0],
            'daily' => $query('SELECT viewed_on AS day, COUNT(*) AS views, COUNT(DISTINCT visitor_hash) AS visitors FROM page_views WHERE viewed_on >= :since GROUP BY viewed_on ORDER BY viewed_on DESC'),
            'pages' => $query('SELECT path AS label, COUNT(*) AS views FROM page_views WHERE viewed_on >= :since GROUP BY path ORDER BY views DESC LIMIT 15'),
            'countries' => array_map(static fn (array $row): array => ['label' => GeoCountry::name((string) $row['label'])] + $row, $query('SELECT COALESCE(country, \'??\') AS label, COUNT(*) AS views FROM page_views WHERE viewed_on >= :since GROUP BY label ORDER BY views DESC LIMIT 20')),
            'referrers' => $query('SELECT referrer_host AS label, COUNT(*) AS views FROM page_views WHERE viewed_on >= :since AND referrer_host IS NOT NULL GROUP BY referrer_host ORDER BY views DESC LIMIT 15'),
            'devices' => $query('SELECT device AS label, COUNT(*) AS views FROM page_views WHERE viewed_on >= :since GROUP BY device ORDER BY views DESC'),
        ];
    }
}
