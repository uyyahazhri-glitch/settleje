-- SettleJe: remembers which Runner Dashboard notifications a runner has read.
-- Run ONCE in phpMyAdmin (database settleje_db). It only ADDS a table; nothing existing is changed or dropped.
CREATE TABLE IF NOT EXISTS `runner_notice_reads` (
  `runner_id`   INT UNSIGNED NOT NULL,
  `notice_hash` CHAR(32)     NOT NULL COMMENT 'md5 of the notice text; a changed text is a new (unread) notice',
  `read_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`runner_id`, `notice_hash`),
  CONSTRAINT `fk_rnr_runner` FOREIGN KEY (`runner_id`)
    REFERENCES `runners` (`runner_id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
