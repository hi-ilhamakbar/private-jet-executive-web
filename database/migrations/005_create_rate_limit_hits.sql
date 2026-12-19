CREATE TABLE IF NOT EXISTS rate_limit_hits (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    bucket VARCHAR(32) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    hit_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY rate_limit_hits_lookup (bucket, ip_hash, hit_at),
    KEY rate_limit_hits_hit_at (hit_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
