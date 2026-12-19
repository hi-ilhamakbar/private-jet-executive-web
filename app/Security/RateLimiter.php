<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Database;
use PDO;

/**
 * Per-IP attempt counter stored in MySQL, so bots without cookies are limited too.
 * Only a SHA-256 hash of the IP is kept, and rows are pruned after one day.
 */
final class RateLimiter
{
    private static ?PDO $database = null;

    public static function tooMany(string $bucket, int $max, int $windowSeconds): bool
    {
        $statement = self::db()->prepare('SELECT COUNT(*) FROM rate_limit_hits WHERE bucket = :bucket AND ip_hash = :ip AND hit_at > :since');
        $statement->execute(['bucket' => $bucket, 'ip' => self::ipHash(), 'since' => time() - $windowSeconds]);
        return (int) $statement->fetchColumn() >= $max;
    }

    public static function record(string $bucket): void
    {
        self::db()->prepare('INSERT INTO rate_limit_hits (bucket, ip_hash, hit_at) VALUES (:bucket, :ip, :now)')
            ->execute(['bucket' => $bucket, 'ip' => self::ipHash(), 'now' => time()]);

        if (random_int(1, 50) === 1) {
            self::db()->prepare('DELETE FROM rate_limit_hits WHERE hit_at < :cutoff')->execute(['cutoff' => time() - 86400]);
        }
    }

    public static function clear(string $bucket): void
    {
        self::db()->prepare('DELETE FROM rate_limit_hits WHERE bucket = :bucket AND ip_hash = :ip')
            ->execute(['bucket' => $bucket, 'ip' => self::ipHash()]);
    }

    private static function ipHash(): string
    {
        // shortcut: REMOTE_ADDR only; behind Cloudflare or another proxy every visitor shares one IP, so read its trusted header then.
        return hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
    }

    private static function db(): PDO
    {
        return self::$database ??= Database::connect();
    }
}
