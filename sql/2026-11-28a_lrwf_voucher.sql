CREATE TABLE IF NOT EXISTS evt_lrwf_settings (
    id INT NOT NULL PRIMARY KEY,
    claims_open TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB;
INSERT IGNORE INTO evt_lrwf_settings (id, claims_open) VALUES (1,0);

CREATE TABLE IF NOT EXISTS evt_lrwf_import_conflict (
    source_row INT NOT NULL PRIMARY KEY,
    phone VARCHAR(20) CHARACTER SET ascii NOT NULL,
    participant_name VARCHAR(200) NOT NULL,
    resolved TINYINT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS evt_lrwf_participant (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    phone VARCHAR(20) CHARACTER SET ascii NOT NULL UNIQUE,
    participant_name VARCHAR(200) NOT NULL,
    award ENUM('PARTICIPANT','WINNER','FAVORITE') NOT NULL DEFAULT 'PARTICIPANT',
    voucher_issue_id BIGINT UNSIGNED NULL UNIQUE,
    claimed_at DATETIME NULL,
    FOREIGN KEY (voucher_issue_id) REFERENCES pos_voucher_issue(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO pos_voucher_campaign
 (campaign_code,campaign_name,issue_mode,voucher_type,discount_value,min_spend_amount,max_discount_amount,valid_day_count,is_active)
VALUES
 ('LRWF-50K','Lasem Rembang Writers Festival - Peserta','MEMBER_TARGETED','AMOUNT',50000,0,0,7,1),
 ('LRWF-100K','Lasem Rembang Writers Festival - Favorit','MEMBER_TARGETED','AMOUNT',100000,0,0,7,1);
