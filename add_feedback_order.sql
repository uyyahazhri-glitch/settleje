-- SettleJe: link a feedback record to the order it is about (approved). Run ONCE in phpMyAdmin on `settleje_db`.
-- Never re-import settleje_database.sql (it contains DROP TABLE). Existing rows keep order_id = NULL (nothing is changed or deleted).
-- One feedback per order and role; the runner of the order is read through orders.runner_id (feedback.runner_id stays NULL
-- for customer feedback, as the existing chk_feedback_submitter constraint requires).
ALTER TABLE `feedback`
  ADD COLUMN `order_id` INT UNSIGNED NULL DEFAULT NULL AFTER `runner_id`,
  ADD UNIQUE KEY `uq_feedback_order_role` (`order_id`, `submitted_by_role`),
  ADD CONSTRAINT `fk_feedback_order` FOREIGN KEY (`order_id`)
    REFERENCES `orders` (`order_id`) ON DELETE RESTRICT ON UPDATE RESTRICT;
