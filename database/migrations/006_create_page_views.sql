CREATE TABLE IF NOT EXISTS page_views (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    viewed_on DATE NOT NULL,
    path VARCHAR(190) NOT NULL,
    referrer_host VARCHAR(190) NULL,
    device VARCHAR(10) NOT NULL,
    visitor_hash CHAR(64) NOT NULL,
    PRIMARY KEY (id),
    KEY page_views_viewed_on (viewed_on)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
