CREATE TABLE IF NOT EXISTS fin_mutation_reconciliation (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
 account_id BIGINT UNSIGNED NOT NULL,
 direction ENUM('IN','OUT') NOT NULL,
 expected_amount DECIMAL(18,2) NOT NULL,
 actual_amount DECIMAL(18,2) NULL,
 difference_amount DECIMAL(18,2) NULL,
 posting_date DATE NOT NULL,
 status ENUM('UNCHECKED','MATCHED','OPEN','POSTED') NOT NULL DEFAULT 'UNCHECKED',
 resolution_type ENUM('NONE','IN','OUT','TRANSFER') NOT NULL DEFAULT 'NONE',
 report_category VARCHAR(32) NULL,
 counter_account_id BIGINT UNSIGNED NULL,
 settlement_control_id BIGINT UNSIGNED NULL,
 settlement_charge_id BIGINT UNSIGNED NULL,
 notes VARCHAR(255) NULL,
 mutation_id BIGINT UNSIGNED NULL,
 counter_mutation_id BIGINT UNSIGNED NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 updated_by BIGINT UNSIGNED NOT NULL,
 posted_by BIGINT UNSIGNED NULL,
 posted_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 KEY idx_mr_account (account_id,status),
 CONSTRAINT fk_mr_account FOREIGN KEY (account_id) REFERENCES fin_company_account(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS fin_mutation_reconciliation_source (
 mutation_id BIGINT UNSIGNED PRIMARY KEY,
 reconciliation_id BIGINT UNSIGNED NOT NULL,
 amount_snapshot DECIMAL(18,2) NOT NULL,
 KEY idx_mrs_recon (reconciliation_id),
 CONSTRAINT fk_mrs_mutation FOREIGN KEY (mutation_id) REFERENCES fin_account_mutation_log(id),
 CONSTRAINT fk_mrs_recon FOREIGN KEY (reconciliation_id) REFERENCES fin_mutation_reconciliation(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO sys_page (page_code,page_name,module,matrix_group,description,is_active)
VALUES ('finance.mutation_reconciliation.index','Rekonsiliasi Mutasi','FINANCE','FINANCE','Screening mutasi rekening individual dan settlement gabungan dengan posting selisih ter-audit.',1)
ON DUPLICATE KEY UPDATE page_name=VALUES(page_name),description=VALUES(description),is_active=1;
INSERT INTO sys_menu (menu_code,menu_label,icon,url,page_id,sort_order,is_active,sidebar_type,parent_id)
SELECT 'finance.mutation_reconciliation','Rekonsiliasi Mutasi','ri-list-check-3','/finance-reports/mutation-reconciliation',p.id,7,1,'MAIN',m.id
FROM sys_page p JOIN sys_menu m ON m.menu_code='grp.finance' WHERE p.page_code='finance.mutation_reconciliation.index'
ON DUPLICATE KEY UPDATE menu_label=VALUES(menu_label),url=VALUES(url),page_id=VALUES(page_id),parent_id=VALUES(parent_id),sort_order=VALUES(sort_order),is_active=1;
INSERT IGNORE INTO auth_role_permission (role_id,page_id,can_view,can_create,can_edit,can_delete,can_export,created_at)
SELECT r.role_id,p.id,r.can_view,r.can_create,r.can_edit,0,0,NOW() FROM auth_role_permission r
JOIN sys_page old ON old.id=r.page_id AND old.page_code='finance.cash_reconciliation.index'
JOIN sys_page p ON p.page_code='finance.mutation_reconciliation.index';
UPDATE auth_role r JOIN auth_role_permission a ON a.role_id=r.id JOIN sys_page p ON p.id=a.page_id
SET r.permissions_updated_at=NOW() WHERE p.page_code='finance.mutation_reconciliation.index';
