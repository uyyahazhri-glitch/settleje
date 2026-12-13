-- SettleJe: remembers which Customer Dashboard notifications a customer has read.
-- Run ONCE in phpMyAdmin (database settleje_db). It only ADDS a table; nothing existing is changed or dropped.
CREATE TABLE IF NOT EXISTS `customer_notice_reads` (
  `customer_id` INT UNSIGNED NOT NULL,
  `notice_key`  VARCHAR(40)  NOT NULL,
  `notice_hash` CHAR(32)     NOT NULL,
  `read_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`customer_id`, `notice_key`),
  CONSTRAINT `fk_cnr_customer` FOREIGN KEY (`customer_id`)
    REFERENCES `customers` (`customer_id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
