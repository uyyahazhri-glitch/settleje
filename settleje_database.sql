-- =====================================================================
-- SettleJe - Student Runner and Essential Item Delivery Management System
-- Universiti Utara Malaysia (UUM) - Final Year Project
-- File     : settleje_database.sql
-- Engine   : MySQL 8.0.16+ / MariaDB 10.2.1+ (InnoDB, utf8mb4)
-- Import   : phpMyAdmin > Import > choose this file > Go
-- Notes    : CHECK constraints are enforced on MySQL 8.0.16+ and
--            MariaDB 10.2.1+. On older servers they are parsed but ignored,
--            so the PHP application must also validate the same rules.
-- =====================================================================

SET NAMES utf8mb4;
SET time_zone = '+08:00';
SET FOREIGN_KEY_CHECKS = 0;

CREATE DATABASE IF NOT EXISTS `settleje_db`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;

USE `settleje_db`;

-- Drop in reverse dependency order so the script can be re-imported safely
DROP TABLE IF EXISTS `runner_notice_reads`;
DROP TABLE IF EXISTS `system_reports`;
DROP TABLE IF EXISTS `customer_notice_reads`;
DROP TABLE IF EXISTS `feedback`;
DROP TABLE IF EXISTS `runner_subscriptions`;
DROP TABLE IF EXISTS `order_cancellations`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `order_messages`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `delivery_fee_settings`;
DROP TABLE IF EXISTS `runners`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `admins`;

-- =====================================================================
-- 1. USER TABLES
-- =====================================================================

-- ---------------------------------------------------------------------
-- admins
-- ---------------------------------------------------------------------
CREATE TABLE `admins` (
  `admin_id`       INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(100) NOT NULL,
  `email`          VARCHAR(150) NOT NULL,
  `password_hash`  VARCHAR(255) NOT NULL COMMENT 'Output of PHP password_hash(); never plain text',
  `account_status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`admin_id`),
  UNIQUE KEY `uq_admins_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- customers
-- ---------------------------------------------------------------------
CREATE TABLE `customers` (
  `customer_id`    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(100) NOT NULL,
  `student_id`     VARCHAR(20)  NOT NULL,
  `email`          VARCHAR(150) NOT NULL,
  `phone_number`   VARCHAR(20)  NOT NULL,
  `password_hash`  VARCHAR(255) NOT NULL COMMENT 'Output of PHP password_hash(); never plain text',
  `gender`         ENUM('Male','Female','Other') NULL DEFAULT NULL COMMENT 'Optional; used only by the optional report filter',
  `account_status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Active',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`customer_id`),
  UNIQUE KEY `uq_customers_email` (`email`),
  UNIQUE KEY `uq_customers_student_id` (`student_id`),
  KEY `idx_customers_account_status` (`account_status`),
  KEY `idx_customers_gender` (`gender`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- runners
-- account_status (Active/Inactive) and availability (Online/Offline)
-- are deliberately stored in SEPARATE columns.
-- ---------------------------------------------------------------------
CREATE TABLE `runners` (
  `runner_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`           VARCHAR(100) NOT NULL,
  `student_id`     VARCHAR(20)  NOT NULL,
  `email`          VARCHAR(150) NOT NULL,
  `phone_number`   VARCHAR(20)  NOT NULL,
  `password_hash`  VARCHAR(255) NOT NULL COMMENT 'Output of PHP password_hash(); never plain text',
  `account_status` ENUM('Active','Inactive') NOT NULL DEFAULT 'Inactive',
  `availability`   ENUM('Online','Offline')  NOT NULL DEFAULT 'Offline',
  `qr_image_path`  VARCHAR(255) NULL DEFAULT NULL COMMENT 'File path of the runner payment QR image (not binary data)',
  `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`runner_id`),
  UNIQUE KEY `uq_runners_email` (`email`),
  UNIQUE KEY `uq_runners_student_id` (`student_id`),
  KEY `idx_runners_status_availability` (`account_status`,`availability`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 2. CONFIGURATION
-- =====================================================================

-- ---------------------------------------------------------------------
-- delivery_fee_settings
-- Current fee per delivery category, managed by admin.
-- Orders COPY the fee into orders.delivery_fee, so changing this table
-- never alters historical orders.
-- ---------------------------------------------------------------------
CREATE TABLE `delivery_fee_settings` (
  `fee_id`              TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `delivery_category`   ENUM('Campus','Out-Campus') NOT NULL,
  `fee_amount`          DECIMAL(10,2) NOT NULL,
  `updated_by_admin_id` INT UNSIGNED NULL DEFAULT NULL,
  `created_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`fee_id`),
  UNIQUE KEY `uq_fee_category` (`delivery_category`),
  KEY `idx_fee_updated_by` (`updated_by_admin_id`),
  CONSTRAINT `chk_fee_amount_nonneg` CHECK (`fee_amount` >= 0),
  CONSTRAINT `fk_fee_admin` FOREIGN KEY (`updated_by_admin_id`)
    REFERENCES `admins` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 3. ORDER MANAGEMENT
-- =====================================================================

-- ---------------------------------------------------------------------
-- orders
-- order_status tracks the order/delivery workflow ONLY.
-- Payment state lives in `payments`; cancellation details in `order_cancellations`.
-- item_cost and delivery_fee are stored separately; total_amount is
-- computed by the database so Total = Item Cost + Delivery Fee always holds.
-- Runner delivery income for an order = delivery_fee (kept separate from total).
-- ---------------------------------------------------------------------
CREATE TABLE `orders` (
  `order_id`              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id`           INT UNSIGNED NOT NULL,
  `runner_id`             INT UNSIGNED NOT NULL,
  `order_datetime`        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `delivery_location`     VARCHAR(255) NOT NULL,
  `delivery_category`     ENUM('Campus','Out-Campus') NOT NULL,
  `item_cost`             DECIMAL(10,2) NOT NULL DEFAULT 0.00 COMMENT 'Entered after runner accepts; 0.00 until then',
  `delivery_fee`          DECIMAL(10,2) NOT NULL COMMENT 'Snapshot of the fee at order time (RM3 Campus / RM5 Out-Campus by default)',
  `payment_preference`    ENUM('QR','Cash') NULL DEFAULT NULL COMMENT 'Customer''s preferred payment method chosen when confirming the order (preference only, not a payment)',
  `total_amount`          DECIMAL(10,2) GENERATED ALWAYS AS (`item_cost` + `delivery_fee`) STORED,
  `order_status`          ENUM('Pending','Accepted','Rejected','In Progress','Delivered','Completed','Cancelled')
                          NOT NULL DEFAULT 'Pending',
  `runner_responded_at`   DATETIME NULL DEFAULT NULL COMMENT 'When runner accepted or rejected',
  `cost_confirmed_at`     DATETIME NULL DEFAULT NULL COMMENT 'When customer reviewed/confirmed item cost, fee and total',
  `runner_delivered_at`   DATETIME NULL DEFAULT NULL COMMENT 'Runner clicked Items Delivered',
  `customer_received_at`  DATETIME NULL DEFAULT NULL COMMENT 'Customer clicked Items Received',
  `completed_at`          DATETIME NULL DEFAULT NULL,
  `created_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_orders_customer_status` (`customer_id`,`order_status`),
  KEY `idx_orders_runner_datetime` (`runner_id`,`order_datetime`),
  KEY `idx_orders_datetime` (`order_datetime`),
  KEY `idx_orders_status` (`order_status`),
  KEY `idx_orders_category` (`delivery_category`),
  CONSTRAINT `chk_orders_item_cost_nonneg` CHECK (`item_cost` >= 0),
  CONSTRAINT `chk_orders_fee_nonneg` CHECK (`delivery_fee` >= 0),
  CONSTRAINT `chk_orders_completed_confirmations` CHECK (
    `order_status` <> 'Completed'
    OR (`runner_delivered_at` IS NOT NULL AND `customer_received_at` IS NOT NULL)
  ),
  CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`)
    REFERENCES `customers` (`customer_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_orders_runner` FOREIGN KEY (`runner_id`)
    REFERENCES `runners` (`runner_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- order_items  (item name, details, quantity agreed through the chatbox)
-- ---------------------------------------------------------------------
CREATE TABLE `order_items` (
  `order_item_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`      INT UNSIGNED NOT NULL,
  `item_name`     VARCHAR(150) NOT NULL,
  `item_details`  TEXT NULL,
  `quantity`      INT UNSIGNED NOT NULL DEFAULT 1,
  `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_item_id`),
  KEY `idx_order_items_order` (`order_id`),
  CONSTRAINT `chk_order_items_qty` CHECK (`quantity` > 0),
  CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`)
    REFERENCES `orders` (`order_id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- order_messages  (chatbox between the customer and the selected runner)
-- Exactly one of sender_customer_id / sender_runner_id is set,
-- matching sender_role.
-- ---------------------------------------------------------------------
CREATE TABLE `order_messages` (
  `message_id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`           INT UNSIGNED NOT NULL,
  `sender_role`        ENUM('Customer','Runner') NOT NULL,
  `sender_customer_id` INT UNSIGNED NULL DEFAULT NULL,
  `sender_runner_id`   INT UNSIGNED NULL DEFAULT NULL,
  `message_text`       TEXT NOT NULL,
  `sent_at`            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`message_id`),
  KEY `idx_messages_order_sent` (`order_id`,`sent_at`),
  KEY `idx_messages_customer` (`sender_customer_id`),
  KEY `idx_messages_runner` (`sender_runner_id`),
  CONSTRAINT `chk_messages_sender` CHECK (
    (`sender_role` = 'Customer' AND `sender_customer_id` IS NOT NULL AND `sender_runner_id` IS NULL)
    OR
    (`sender_role` = 'Runner' AND `sender_runner_id` IS NOT NULL AND `sender_customer_id` IS NULL)
  ),
  CONSTRAINT `fk_messages_order` FOREIGN KEY (`order_id`)
    REFERENCES `orders` (`order_id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_messages_customer` FOREIGN KEY (`sender_customer_id`)
    REFERENCES `customers` (`customer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_messages_runner` FOREIGN KEY (`sender_runner_id`)
    REFERENCES `runners` (`runner_id`) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 4. PAYMENT MANAGEMENT (separate from order status)
-- One payment record per order (UNIQUE order_id).
-- payment_status : QR  -> Pending -> Awaiting Verification -> Paid / Rejected
--                  Cash-> Pending -> Paid (runner records cash received)
-- refund_status  : tracked manually; no payment-gateway / auto-refund.
-- ---------------------------------------------------------------------
CREATE TABLE `payments` (
  `payment_id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`               INT UNSIGNED NOT NULL,
  `payment_method`         ENUM('QR','Cash') NOT NULL,
  `amount`                 DECIMAL(10,2) NOT NULL COMMENT 'Total customer payment (copy of orders.total_amount when payment is created)',
  `payment_proof_path`     VARCHAR(255) NULL DEFAULT NULL COMMENT 'File path of uploaded proof (QR only)',
  `payment_status`         ENUM('Pending','Awaiting Verification','Paid','Rejected') NOT NULL DEFAULT 'Pending',
  `verified_by_runner_id`  INT UNSIGNED NULL DEFAULT NULL,
  `verified_at`            DATETIME NULL DEFAULT NULL COMMENT 'When runner verified proof / recorded cash',
  `refund_status`          ENUM('Not Applicable','Refund Pending','Refunded') NOT NULL DEFAULT 'Not Applicable',
  `refund_amount`          DECIMAL(10,2) NULL DEFAULT NULL,
  `refunded_at`            DATETIME NULL DEFAULT NULL,
  `refund_note`            VARCHAR(255) NULL DEFAULT NULL,
  `created_at`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `uq_payments_order` (`order_id`),
  KEY `idx_payments_status` (`payment_status`),
  KEY `idx_payments_refund_status` (`refund_status`),
  KEY `idx_payments_verified_by` (`verified_by_runner_id`),
  CONSTRAINT `chk_payments_amount_nonneg` CHECK (`amount` >= 0),
  CONSTRAINT `chk_payments_refund_nonneg` CHECK (`refund_amount` IS NULL OR `refund_amount` >= 0),
  CONSTRAINT `chk_payments_cash_no_proof` CHECK (`payment_method` = 'QR' OR `payment_proof_path` IS NULL),
  CONSTRAINT `fk_payments_order` FOREIGN KEY (`order_id`)
    REFERENCES `orders` (`order_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_payments_runner` FOREIGN KEY (`verified_by_runner_id`)
    REFERENCES `runners` (`runner_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 5. CANCELLATION (cancelled orders are never deleted)
-- ---------------------------------------------------------------------
CREATE TABLE `order_cancellations` (
  `cancellation_id`                INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id`                       INT UNSIGNED NOT NULL,
  `cancelled_by`                   ENUM('Customer','Runner') NOT NULL,
  `cancellation_reason`            TEXT NOT NULL,
  `cancelled_at`                   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `order_status_before_cancel`     ENUM('Pending','Accepted','Rejected','In Progress','Delivered','Completed','Cancelled') NOT NULL
                                   COMMENT 'Order status at the moment of cancellation',
  `payment_status_at_cancel`       ENUM('Pending','Awaiting Verification','Paid','Rejected') NULL DEFAULT NULL
                                   COMMENT 'NULL when no payment record existed yet',
  `created_at`                     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`cancellation_id`),
  UNIQUE KEY `uq_cancellations_order` (`order_id`),
  KEY `idx_cancellations_cancelled_at` (`cancelled_at`),
  KEY `idx_cancellations_by` (`cancelled_by`),
  CONSTRAINT `fk_cancellations_order` FOREIGN KEY (`order_id`)
    REFERENCES `orders` (`order_id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 6. RUNNER SUBSCRIPTION (SettleJe revenue; separate from orders/payments)
-- RM10 per month. Monthly only; no gateway, no other plans.
-- ---------------------------------------------------------------------
CREATE TABLE `runner_subscriptions` (
  `subscription_id`      INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `runner_id`            INT UNSIGNED NOT NULL,
  `amount`               DECIMAL(10,2) NOT NULL DEFAULT 10.00 COMMENT 'RM10 per month',
  `start_date`           DATE NULL DEFAULT NULL COMMENT 'NULL until Admin approves the payment; start day counts',
  `end_date`             DATE NULL DEFAULT NULL COMMENT 'start_date + 29 days (30 days, both days included)',
  `subscription_status`  ENUM('Pending','Active','Expired','Cancelled') NOT NULL DEFAULT 'Pending',
  `payment_status`       ENUM('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
  `payment_date`         DATETIME NULL DEFAULT NULL,
  `proof_status`         ENUM('Not Submitted','Submitted','Rejected','Approved') NOT NULL DEFAULT 'Not Submitted',
  `payment_proof_path`   VARCHAR(255) NULL DEFAULT NULL,
  `proof_submitted_at`   DATETIME NULL DEFAULT NULL,
  `verified_at`          DATETIME NULL DEFAULT NULL,
  `verified_by_admin_id` INT UNSIGNED NULL DEFAULT NULL,
  `rejection_reason`     VARCHAR(255) NULL DEFAULT NULL,
  `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`subscription_id`),
  KEY `idx_subs_proof_status` (`proof_status`),
  KEY `idx_subs_runner_status` (`runner_id`,`subscription_status`),
  KEY `idx_subs_end_date` (`end_date`),
  KEY `idx_subs_payment_status` (`payment_status`),
  CONSTRAINT `chk_subs_amount_pos` CHECK (`amount` > 0),
  CONSTRAINT `chk_subs_dates` CHECK (`end_date` >= `start_date`),
  CONSTRAINT `chk_subs_payment_date` CHECK (`payment_status` = 'Paid' OR `payment_date` IS NULL),
  CONSTRAINT `fk_subs_runner` FOREIGN KEY (`runner_id`)
    REFERENCES `runners` (`runner_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT `fk_subs_verified_admin` FOREIGN KEY (`verified_by_admin_id`)
    REFERENCES `admins` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =====================================================================
-- 7. FEEDBACK TO ADMIN (about the system / admin service only)
-- Exactly one of customer_id / runner_id is set, matching submitted_by_role.
-- ---------------------------------------------------------------------
CREATE TABLE `feedback` (
  `feedback_id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `submitted_by_role`    ENUM('Customer','Runner') NOT NULL,
  `customer_id`          INT UNSIGNED NULL DEFAULT NULL,
  `runner_id`            INT UNSIGNED NULL DEFAULT NULL,
  `order_id`             INT UNSIGNED NULL DEFAULT NULL COMMENT 'The completed order this feedback is about (NULL = general feedback)',
  `rating`               TINYINT UNSIGNED NULL DEFAULT NULL COMMENT 'Optional 1-5 stars',
  `comments`             TEXT NOT NULL,
  `status`               ENUM('Pending','In Review','Resolved') NOT NULL DEFAULT 'Pending',
  `admin_action_taken`   TEXT NULL DEFAULT NULL,
  `handled_by_admin_id`  INT UNSIGNED NULL DEFAULT NULL,
  `resolved_at`          DATETIME NULL DEFAULT NULL,
  `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`feedback_id`),
  KEY `idx_feedback_status` (`status`),
  KEY `idx_feedback_customer` (`customer_id`),
  KEY `idx_feedback_runner` (`runner_id`),
  KEY `idx_feedback_admin` (`handled_by_admin_id`),
  UNIQUE KEY `uq_feedback_order_role` (`order_id`, `submitted_by_role`),
  CONSTRAINT `chk_feedback_rating` CHECK (`rating` IS NULL OR `rating` BETWEEN 1 AND 5),
  CONSTRAINT `chk_feedback_submitter` CHECK (
    (`submitted_by_role` = 'Customer' AND `customer_id` IS NOT NULL AND `runner_id` IS NULL)
    OR
    (`submitted_by_role` = 'Runner' AND `runner_id` IS NOT NULL AND `customer_id` IS NULL)
  ),
  CONSTRAINT `fk_feedback_customer` FOREIGN KEY (`customer_id`)
    REFERENCES `customers` (`customer_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_feedback_runner` FOREIGN KEY (`runner_id`)
    REFERENCES `runners` (`runner_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_feedback_order` FOREIGN KEY (`order_id`)
    REFERENCES `orders` (`order_id`) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT `fk_feedback_admin` FOREIGN KEY (`handled_by_admin_id`)
    REFERENCES `admins` (`admin_id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- =====================================================================
-- 8. SEED DATA
-- =====================================================================

-- Initial admin: PLACEHOLDER ONLY.
-- The password_hash below is NOT a valid hash, so nobody can log in with it.
-- Generate a real hash in PHP:  echo password_hash('YourStrongPassword', PASSWORD_DEFAULT);
-- then run:  UPDATE admins SET password_hash = '<hash>' WHERE admin_id = 1;
INSERT INTO `admins` (`name`, `email`, `password_hash`, `account_status`) VALUES
  ('System Admin', 'admin@settleje.example', 'REPLACE_WITH_PHP_PASSWORD_HASH_OUTPUT', 'Active');

-- Delivery fee configuration: Campus RM3, Out-Campus RM5 (per order)
INSERT INTO `delivery_fee_settings` (`delivery_category`, `fee_amount`, `updated_by_admin_id`) VALUES
  ('Campus',     3.00, 1),
  ('Out-Campus', 5.00, 1);

-- =====================================================================
-- 8. CUSTOMER NOTIFICATION READ STATE (which Dashboard notices a customer has read)
-- ---------------------------------------------------------------------
CREATE TABLE `customer_notice_reads` (
  `customer_id` INT UNSIGNED NOT NULL,
  `notice_key`  VARCHAR(40)  NOT NULL,
  `notice_hash` CHAR(32)     NOT NULL,
  `read_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`customer_id`, `notice_key`),
  CONSTRAINT `fk_cnr_customer` FOREIGN KEY (`customer_id`)
    REFERENCES `customers` (`customer_id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- 9. SYSTEM REPORTS (customers and runners report system problems; admin reviews and resolves them)
-- ---------------------------------------------------------------------
CREATE TABLE `system_reports` (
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

-- =====================================================================
-- 10. RUNNER NOTIFICATION READ STATE (which Dashboard notices a runner has read)
-- ---------------------------------------------------------------------
CREATE TABLE `runner_notice_reads` (
  `runner_id`   INT UNSIGNED NOT NULL,
  `notice_hash` CHAR(32)     NOT NULL COMMENT 'md5 of the notice text; a changed text is a new (unread) notice',
  `read_at`     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`runner_id`, `notice_hash`),
  CONSTRAINT `fk_rnr_runner` FOREIGN KEY (`runner_id`)
    REFERENCES `runners` (`runner_id`)
    ON DELETE CASCADE ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================================
-- END OF FILE
-- =====================================================================
