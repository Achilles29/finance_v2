ALTER TABLE `shop_roastery_settings`
  ADD COLUMN IF NOT EXISTS `checkout_enabled` TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS `company_account_id` BIGINT UNSIGNED NULL;

ALTER TABLE `shop_roastery_order`
  ADD COLUMN IF NOT EXISTS `company_account_id` BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS `account_mutation_id` BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS `provider_checked_at` DATETIME NULL,
  ADD COLUMN IF NOT EXISTS `stock_posted_at` DATETIME NULL;
