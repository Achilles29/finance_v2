CREATE TABLE IF NOT EXISTS `shop_roastery_location_area` (
  `location_id` BIGINT UNSIGNED NOT NULL,
  `destination_id` BIGINT UNSIGNED NOT NULL,
  `destination_label` VARCHAR(255) NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`location_id`),
  CONSTRAINT `fk_roastery_area_location` FOREIGN KEY (`location_id`) REFERENCES `crm_member_delivery_location` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
