ALTER TABLE `shop_roastery_settings`
  ADD COLUMN IF NOT EXISTS `pos_sales_channel_id` BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS `pos_payment_method_id` BIGINT UNSIGNED NULL;

ALTER TABLE `shop_roastery_order`
  ADD COLUMN IF NOT EXISTS `shipping_mutation_id` BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS `pos_order_id` BIGINT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS `pos_payment_line_id` BIGINT UNSIGNED NULL;

INSERT IGNORE INTO pos_sales_channel
  (channel_code, channel_name, service_type_default, allowed_service_types, marketplace_fee_percent, is_default, is_active, notes)
VALUES ('ROASTERY_ONLINE', 'Roastery Online', 'DELIVERY', 'PICKUP,DELIVERY', 0, 0, 1, 'Pesanan toko Roastery');

INSERT IGNORE INTO pos_payment_method
  (method_code, method_name, method_type, company_account_id, requires_reference_no, show_in_cashier, is_active, notes)
SELECT 'ROASTERY_QRIS', 'QRIS Roastery', 'QRIS', company_account_id, 1, 0, 1, 'Pembayaran QRIS toko Roastery'
FROM shop_roastery_settings WHERE id = 1 AND company_account_id IS NOT NULL;

UPDATE shop_roastery_settings
SET pos_sales_channel_id = (SELECT id FROM pos_sales_channel WHERE channel_code = 'ROASTERY_ONLINE' LIMIT 1),
    pos_payment_method_id = (SELECT id FROM pos_payment_method WHERE method_code = 'ROASTERY_QRIS' LIMIT 1)
WHERE id = 1;
