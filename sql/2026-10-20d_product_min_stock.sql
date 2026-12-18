-- Minimum stock threshold for finished products, expressed in the product sales UOM.
ALTER TABLE `mst_product`
  ADD COLUMN IF NOT EXISTS `min_stock` DECIMAL(18,4) NOT NULL DEFAULT 0.0000 AFTER `stock_mode`;
