CREATE TABLE IF NOT EXISTS `lp_roastery_shipping_product` (
  `product_id` BIGINT UNSIGNED NOT NULL,
  `weight_grams` INT UNSIGNED NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`product_id`),
  CONSTRAINT `fk_lp_roastery_shipping_product` FOREIGN KEY (`product_id`) REFERENCES `mst_product` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
