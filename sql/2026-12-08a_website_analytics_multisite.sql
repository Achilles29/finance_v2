CREATE TABLE IF NOT EXISTS web_traffic_site_daily (
 site VARCHAR(16) NOT NULL,
 metric_date DATE NOT NULL,
 dimension VARCHAR(24) NOT NULL,
 bucket VARCHAR(160) NOT NULL,
 hits INT UNSIGNED NOT NULL DEFAULT 0,
 visitor_estimate INT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(site,metric_date,dimension,bucket)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS web_traffic_site_refresh (
 site VARCHAR(16) NOT NULL PRIMARY KEY,
 refreshed_at DATETIME NOT NULL,
 first_date DATE NULL,
 last_date DATE NULL
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS web_traffic_shop_event (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 event_minute DATETIME NOT NULL,
 event_code VARCHAR(32) NOT NULL,
 hits INT UNSIGNED NOT NULL,
 UNIQUE KEY uq_web_shop_minute(event_minute,event_code)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS web_traffic_member_daily (
 metric_date DATE NOT NULL,
 member_id BIGINT UNSIGNED NOT NULL,
 page VARCHAR(80) NOT NULL,
 hits INT UNSIGNED NOT NULL DEFAULT 0,
 last_seen DATETIME NOT NULL,
 PRIMARY KEY(metric_date,member_id,page)
) ENGINE=InnoDB;
