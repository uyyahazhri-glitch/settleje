-- SettleJe: Runner Subscription (RM10 / 30 days) - APPROVED database changes. Run ONCE in phpMyAdmin (SQL tab) on settleje_db.
-- Back up first (phpMyAdmin > Export). Do NOT re-import settleje_database.sql. No existing rows are deleted or rewritten.

-- 1) runner_subscriptions: allow "not yet activated" (NULL dates) and track the payment proof + admin decision.
--    Existing columns, rows and constraints are kept (chk_subs_dates still applies when both dates are set).
ALTER TABLE runner_subscriptions
  MODIFY COLUMN start_date DATE NULL DEFAULT NULL,
  MODIFY COLUMN end_date   DATE NULL DEFAULT NULL,
  ADD COLUMN proof_status ENUM('Not Submitted','Submitted','Rejected','Approved') NOT NULL DEFAULT 'Not Submitted' AFTER payment_date,
  ADD COLUMN payment_proof_path   VARCHAR(255) NULL DEFAULT NULL AFTER proof_status,
  ADD COLUMN proof_submitted_at   DATETIME     NULL DEFAULT NULL AFTER payment_proof_path,
  ADD COLUMN verified_at          DATETIME     NULL DEFAULT NULL AFTER proof_submitted_at,
  ADD COLUMN verified_by_admin_id INT UNSIGNED NULL DEFAULT NULL AFTER verified_at,
  ADD COLUMN rejection_reason     VARCHAR(255) NULL DEFAULT NULL AFTER verified_by_admin_id,
  ADD KEY idx_subs_proof_status (proof_status),
  ADD CONSTRAINT fk_subs_verified_admin FOREIGN KEY (verified_by_admin_id)
      REFERENCES admins (admin_id) ON DELETE SET NULL ON UPDATE CASCADE;

-- 2) subscription_fee_settings (the existing single-row table): admin-configured payment instructions.
--    All NULL until the administrator fills them in on Admin > Subscription Fee Management. No bank details are invented.
ALTER TABLE subscription_fee_settings
  ADD COLUMN bank_name            VARCHAR(100) NULL DEFAULT NULL,
  ADD COLUMN account_holder_name  VARCHAR(150) NULL DEFAULT NULL,
  ADD COLUMN bank_account_number  VARCHAR(30)  NULL DEFAULT NULL,
  ADD COLUMN duitnow_qr_path      VARCHAR(255) NULL DEFAULT NULL;

-- 3) runners: safety net so any new runner row is Inactive even if some code path forgets to say so.
--    (The registration code will also set 'Inactive' explicitly.) Existing runners keep their current status.
ALTER TABLE runners
  MODIFY COLUMN account_status ENUM('Active','Inactive') NOT NULL DEFAULT 'Inactive';
