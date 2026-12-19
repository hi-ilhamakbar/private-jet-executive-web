<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Database;
use App\Core\Environment;
use PDO;

/**
 * Per-IP attempt counter stored in MySQL, so bots without cookies are limited too.
 * Only a keyed hash of the IP (IPv6: its /64 network) is kept, and rows are pruned after one day.
 */
final class RateLimiter
{
    private static ?PDO $database = null;

    /** Records this attempt first, so parallel requests all see each other, then reports whether any limit is exceeded.
     *  @param list<array{0: int, 1: int}> $limits pairs of [max attempts, window in seconds]
     */
    public static function hit(string $bucket, array $limits): bool
    {
        $ip = self::ipHash();
        self::db()->prepare('INSERT INTO rate_limit_hits (bucket, ip_hash, hit_at) VALUES (:bucket, :ip, :now)')
            ->execute(['bucket' => $bucket, 'ip' => $ip, 'now' => time()]);

        if (random_int(1, 50) === 1) {
            self::db()->prepare('DELETE FROM rate_limit_hits WHERE hit_at < :cutoff')->execute(['cutoff' => time() - 86400]);
        }

        $count = self::db()->prepare('SELECT COUNT(*) FROM rate_limit_hits WHERE bucket = :bucket AND ip_hash = :ip AND hit_at > :since');
        foreach ($limits as [$max, $window]) {
            $count->execute(['bucket' => $bucket, 'ip' => $ip, 'since' => time() - $window]);
            if ((int) $count->fetchColumn() > $max) {
                return true;
            }
        }

        return false;
    }

    public static function clear(string $bucket): void
    {
        self::db()->prepare('DELETE FROM rate_limit_hits WHERE bucket = :bucket AND ip_hash = :ip')
            ->execute(['bucket' => $bucket, 'ip' => self::ipHash()]);
    }

    private static function ipHash(): string
    {
        // REMOTE_ADDR is the real visitor IP (no proxy in front). If Cloudflare is ever added, read its trusted header instead.
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        $packed = @inet_pton($ip);
        // One IPv6 user controls a whole /64, so count the network, not the single address.
        $key = $packed !== false && strlen($packed) === 16 ? substr($packed, 0, 8) : $ip;
        // The secret stops anyone holding the table from testing every IPv4 address against it.
        return hash_hmac('sha256', $key, 'rate-limit|' . Environment::get('ADMIN_PASSWORD_HASH'));
    }

    private static function db(): PDO
    {
        return self::$database ??= Database::connect();
    }
}
