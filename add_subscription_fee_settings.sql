-- SettleJe: subscription fee settings (approved). Run ONCE in phpMyAdmin (SQL tab) on settleje_db.
-- Do NOT re-import settleje_database.sql. Back up first (phpMyAdmin > Export).
-- This table only stores the CURRENT fee for NEW subscriptions; runner_subscriptions is never changed by it.
CREATE TABLE IF NOT EXISTS subscription_fee_settings (
  setting_id TINYINT UNSIGNED NOT NULL DEFAULT 1,
  fee_amount DECIMAL(10,2) NOT NULL DEFAULT 10.00,
  updated_by_admin_id INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (setting_id),
  CONSTRAINT chk_sub_fee_single CHECK (setting_id = 1),
  CONSTRAINT chk_sub_fee_positive CHECK (fee_amount > 0)
);
INSERT IGNORE INTO subscription_fee_settings (setting_id, fee_amount) VALUES (1, 10.00);
