-- Reusable monthly target templates with period-specific plans for Finance and Bonus.
CREATE TABLE IF NOT EXISTS fin_target_month_template (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_name VARCHAR(160) NOT NULL,
  source_month CHAR(7) NOT NULL,
  notes VARCHAR(1000) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_target_month_template_active (is_active, template_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fin_target_month_template_plan (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_id BIGINT UNSIGNED NOT NULL,
  source_plan_id BIGINT UNSIGNED NOT NULL,
  target_scope ENUM('DAILY','MONTHLY') NOT NULL,
  source_day TINYINT UNSIGNED NOT NULL DEFAULT 0,
  target_name VARCHAR(160) NOT NULL,
  division_id BIGINT UNSIGNED NULL,
  company_account_id BIGINT UNSIGNED NULL,
  status ENUM('DRAFT','ACTIVE','LOCKED') NOT NULL DEFAULT 'ACTIVE',
  bonus_gate_mode ENUM('NONE','ALL_REQUIRED','WEIGHTED_SCORE') NOT NULL DEFAULT 'WEIGHTED_SCORE',
  min_bonus_score DECIMAL(9,2) NOT NULL DEFAULT 100.00,
  bonus_pool_amount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  bonus_percent_of_profit DECIMAL(9,4) NOT NULL DEFAULT 0.0000,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_target_month_template_source (template_id, source_plan_id),
  KEY idx_target_month_template_plan_lookup (template_id, target_scope, source_day, division_id),
  CONSTRAINT fk_target_month_template_plan_header FOREIGN KEY (template_id)
    REFERENCES fin_target_month_template(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS fin_target_month_template_line (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  template_plan_id BIGINT UNSIGNED NOT NULL,
  metric_group VARCHAR(60) NOT NULL DEFAULT 'GENERAL',
  metric_code VARCHAR(80) NOT NULL,
  metric_label VARCHAR(160) NOT NULL,
  metric_unit VARCHAR(40) NULL,
  metric_scope VARCHAR(40) NOT NULL DEFAULT 'COMPANY',
  comparator ENUM('MIN','MAX','RANGE','EQUAL') NOT NULL DEFAULT 'MIN',
  target_value DECIMAL(18,4) NOT NULL DEFAULT 0.0000,
  minimum_value DECIMAL(18,4) NULL,
  maximum_value DECIMAL(18,4) NULL,
  warning_value DECIMAL(18,4) NULL,
  weight_percent DECIMAL(9,4) NOT NULL DEFAULT 0.0000,
  is_required TINYINT(1) NOT NULL DEFAULT 0,
  notes VARCHAR(1000) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uk_target_month_template_metric (template_plan_id, metric_code),
  CONSTRAINT fk_target_month_template_line_plan FOREIGN KEY (template_plan_id)
    REFERENCES fin_target_month_template_plan(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pay_bonus_target_template_link (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rule_id BIGINT UNSIGNED NOT NULL,
  template_id BIGINT UNSIGNED NOT NULL,
  target_scope ENUM('DAILY','MONTHLY') NOT NULL,
  target_name VARCHAR(160) NOT NULL,
  division_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_bonus_target_template_link (rule_id, template_id, target_scope),
  KEY idx_bonus_target_template_resolve (rule_id, target_scope, template_id),
  CONSTRAINT fk_bonus_target_template_link_template FOREIGN KEY (template_id)
    REFERENCES fin_target_month_template(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

DROP PROCEDURE IF EXISTS finance_add_target_template_plan_columns;
DELIMITER $$
CREATE PROCEDURE finance_add_target_template_plan_columns()
BEGIN
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fin_target_plan' AND COLUMN_NAME = 'template_id'
  ) THEN
    ALTER TABLE fin_target_plan ADD COLUMN template_id BIGINT UNSIGNED NULL AFTER target_code;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fin_target_plan' AND COLUMN_NAME = 'template_plan_id'
  ) THEN
    ALTER TABLE fin_target_plan ADD COLUMN template_plan_id BIGINT UNSIGNED NULL AFTER template_id;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fin_target_plan' AND COLUMN_NAME = 'template_period'
  ) THEN
    ALTER TABLE fin_target_plan ADD COLUMN template_period CHAR(7) NULL AFTER template_plan_id;
  END IF;
  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'fin_target_plan' AND INDEX_NAME = 'idx_fin_target_plan_template_period'
  ) THEN
    ALTER TABLE fin_target_plan ADD KEY idx_fin_target_plan_template_period (template_id, template_period, target_scope, division_id);
  END IF;
END$$
DELIMITER ;
CALL finance_add_target_template_plan_columns();
DROP PROCEDURE finance_add_target_template_plan_columns;

SELECT 'target-template tables and target plan period tracking are ready' AS result;
