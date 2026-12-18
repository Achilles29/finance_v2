SET @lp_roastery_category_new = NOT EXISTS (
  SELECT 1 FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'lp_roastery_product_category'
);

CREATE TABLE IF NOT EXISTS `lp_roastery_product_category` (
  `product_id` BIGINT UNSIGNED NOT NULL,
  `category_code` ENUM('filter','espresso','tools') NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`, `category_code`),
  KEY `idx_lp_roastery_category` (`category_code`, `product_id`),
  CONSTRAINT `fk_lp_roastery_category_product` FOREIGN KEY (`product_id`) REFERENCES `mst_product` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `lp_roastery_product_category` (`product_id`, `category_code`)
SELECT p.id,
       CASE WHEN UPPER(c.name) = 'COFFEE TOOLS' THEN 'tools'
            WHEN UPPER(CONCAT(p.product_name, ' ', COALESCE(p.description, ''))) LIKE '%ESPRESSO%' THEN 'espresso'
            ELSE 'filter' END
FROM mst_product p
JOIN mst_product_division d ON d.id = p.product_division_id AND UPPER(d.code) = 'ROASTERY'
LEFT JOIN mst_product_category c ON c.id = p.product_category_id
WHERE @lp_roastery_category_new = 1
  AND (UPPER(c.name) = 'COFFEE TOOLS'
   OR UPPER(CONCAT(p.product_name, ' ', COALESCE(p.description, ''))) LIKE '%ESPRESSO%'
   OR UPPER(CONCAT(p.product_name, ' ', COALESCE(p.description, ''))) REGEXP 'FILTER|POUR.?OVER|MANUAL BREW|VIETNAM DRIP');
