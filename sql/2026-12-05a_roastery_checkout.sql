-- Roastery orders have their own lifecycle. Product and member records remain
-- in the shared Finance database; POS sales are not created by this migration.
CREATE TABLE IF NOT EXISTS `shop_roastery_settings` (
  `id` TINYINT UNSIGNED NOT NULL,
  `outlet_id` BIGINT UNSIGNED NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  CONSTRAINT `fk_roastery_settings_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `pos_outlet` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `shop_roastery_order` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_no` VARCHAR(40) NOT NULL,
  `access_token_hash` CHAR(64) NOT NULL,
  `request_token_hash` CHAR(64) NOT NULL,
  `member_id` BIGINT UNSIGNED NULL,
  `outlet_id` BIGINT UNSIGNED NOT NULL,
  `recipient_name` VARCHAR(100) NOT NULL,
  `recipient_phone` VARCHAR(24) NOT NULL,
  `fulfillment` ENUM('PICKUP','DELIVERY') NOT NULL,
  `address` VARCHAR(500) NULL,
  `latitude` DECIMAL(10,7) NULL,
  `longitude` DECIMAL(10,7) NULL,
  `destination_id` BIGINT UNSIGNED NULL,
  `destination_label` VARCHAR(255) NULL,
  `courier_code` VARCHAR(30) NULL,
  `courier_name` VARCHAR(100) NULL,
  `courier_service` VARCHAR(100) NULL,
  `courier_eta` VARCHAR(100) NULL,
  `tracking_number` VARCHAR(100) NULL,
  `weight_grams` INT UNSIGNED NOT NULL DEFAULT 0,
  `subtotal` BIGINT UNSIGNED NOT NULL,
  `shipping_fee` BIGINT UNSIGNED NOT NULL DEFAULT 0,
  `total_amount` BIGINT UNSIGNED NOT NULL,
  `payment_status` ENUM('CREATING','PENDING','PAID','EXPIRED','FAILED','UNKNOWN') NOT NULL DEFAULT 'CREATING',
  `fulfillment_status` ENUM('NEW','PROCESSING','SHIPPED','READY','COMPLETED','CANCELLED') NOT NULL DEFAULT 'NEW',
  `midtrans_order_id` VARCHAR(50) NOT NULL,
  `midtrans_transaction_id` VARCHAR(100) NULL,
  `qr_url` VARCHAR(500) NULL,
  `payment_expires_at` DATETIME NULL,
  `paid_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_roastery_order_no` (`order_no`),
  UNIQUE KEY `uq_roastery_request_token` (`request_token_hash`),
  UNIQUE KEY `uq_roastery_midtrans_id` (`midtrans_order_id`),
  KEY `idx_roastery_order_member` (`member_id`, `created_at`),
  KEY `idx_roastery_order_status` (`payment_status`, `fulfillment_status`, `created_at`),
  CONSTRAINT `fk_roastery_order_member` FOREIGN KEY (`member_id`) REFERENCES `crm_member` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_roastery_order_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `pos_outlet` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `shop_roastery_order_item` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` BIGINT UNSIGNED NOT NULL,
  `product_id` BIGINT UNSIGNED NULL,
  `product_name` VARCHAR(200) NOT NULL,
  `quantity` INT UNSIGNED NOT NULL,
  `unit_price` BIGINT UNSIGNED NOT NULL,
  `weight_grams` INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `idx_roastery_item_order` (`order_id`),
  CONSTRAINT `fk_roastery_item_order` FOREIGN KEY (`order_id`) REFERENCES `shop_roastery_order` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_roastery_item_product` FOREIGN KEY (`product_id`) REFERENCES `mst_product` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
