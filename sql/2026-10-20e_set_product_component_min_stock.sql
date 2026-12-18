-- Set the requested operating thresholds for existing master records.
ALTER TABLE `mst_product`
  MODIFY COLUMN `min_stock` DECIMAL(18,4) NOT NULL DEFAULT 10.0000;

UPDATE `mst_product`
SET `min_stock` = 10.0000
WHERE `min_stock` <> 10.0000;

UPDATE `mst_component` c
INNER JOIN `mst_uom` u ON u.id = c.uom_id
SET c.min_stock = 10.0000
WHERE c.component_type = 'PREPARE'
  AND (UPPER(TRIM(u.code)) = 'PRS' OR UPPER(TRIM(u.name)) = 'PORSI')
  AND c.min_stock <> 10.0000;
