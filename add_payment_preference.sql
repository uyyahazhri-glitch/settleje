-- SettleJe: remember the payment method the customer chose on the Review Order Summary.
-- Run ONCE in phpMyAdmin (database settleje_db). Do NOT re-import settleje_database.sql (it DROPs tables).
-- Nullable, so every existing order keeps working (NULL = no preference was chosen).
-- This is only a preference. The real payment status stays in the `payments` table, handled in the Chatbox.
ALTER TABLE `orders`
  ADD COLUMN `payment_preference` ENUM('QR','Cash') NULL DEFAULT NULL
  COMMENT 'Customer''s preferred payment method chosen when confirming the order (a preference only, not a payment)'
  AFTER `delivery_fee`;
