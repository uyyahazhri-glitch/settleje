-- SettleJe: System Report module (Customers and Runners report problems; Admin reviews and resolves them).
-- Run ONCE in phpMyAdmin (database settleje_db). It only ADDS one table; no existing table or record is changed or dropped.
CREATE TABLE IF NOT EXISTS `system_reports` (
  `report_id`              INT UNSIGNED NOT NULL AUTO_INCREMENT COMMENT 'Shown as SR-0001',
  `submitted_by_role`      ENUM('Customer','Runner') NOT NULL,
  `customer_id`            INT UNSIGNED NULL DEFAULT NULL,
  `runner_id`              INT UNSIGNED NULL DEFAULT NULL,
  `submitter_name`         VARCHAR(100) NOT NULL COMMENT 'Copied from the account at submission (record keeping)',
  `submitter_phone`        VARCHAR(20)  NOT NULL COMMENT 'Copied from the account at submission (record keeping)',
  `issue_description`      TEXT NOT NULL,
  `proof_path`             VARCHAR(255) NOT NULL COMMENT 'Relative path under uploads/system_report/',
  `proof_original_name`    VARCHAR(150) NOT NULL,
  `report_status`          ENUM('Submitted','Under Review','Resolved') NOT NULL DEFAULT 'Submitted',
  `review_explanation`     TEXT NULL DEFAULT NULL,
  `resolution_explanation` TEXT NULL DEFAULT NULL,
  `reviewed_by_admin_id`   INT UNSIGNED NULL DEFAULT NULL,
  `resolved_by_admin_id`   INT UNSIGNED NULL DEFAULT NULL,
  `submitted_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `reviewed_at`            DATETIME NULL DEFAULT NULL,
  `resolved_at`            DATETIME NULL DEFAULT NULL,
  `updated_at`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Changed only when an admin acts',
  `submitter_seen_status`  ENUM('Submitted','Under Review','Resolved') NOT NULL DEFAULT 'Submitted' COMMENT 'Last status the submitter opened (notification read state)',
  `admin_seen_at`          DATETIME NULL DEFAULT NULL COMMENT 'When an admin first opened the report (notification read state)',
  PRIMARY KEY (`report_id`),
  KEY `idx_sr_status` (`report_status`),
  KEY `idx_sr_customer` (`customer_id`),
  KEY `idx_sr_runner` (`runner_id`),
  CONSTRAINT `chk_sr_submitter` CHECK (
    (`submitted_by_role` = 'Customer' AND `customer_id` IS NOT NULL AND `runner_id` IS NULL)
    OR
    (`submitted_by_role` = 'Runner' AND `runner_id` IS NOT NULL AND `customer_id` IS NULL)
  ),
  CONSTRAINT `fk_sr_customer`  FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_sr_runner`    FOREIGN KEY (`runner_id`)   REFERENCES `runners` (`runner_id`)     ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_sr_rev_admin` FOREIGN KEY (`reviewed_by_admin_id`) REFERENCES `admins` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `fk_sr_res_admin` FOREIGN KEY (`resolved_by_admin_id`) REFERENCES `admins` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
