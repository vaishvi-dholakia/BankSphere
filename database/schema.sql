-- ============================================================================
-- BankSphere — Hybrid Digital Banking Management System (Educational Simulation)
-- Phase 2: Complete 16-Table Relational Database Schema (MySQL 8.x / InnoDB)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `banksphere`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `banksphere`;

SET NAMES utf8mb4;
SET time_zone = '+05:30';

-- ----------------------------------------------------------------------------
-- 1. users: Shared authentication and role table for Customer, Employee, Admin
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `user_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('customer', 'employee', 'admin') NOT NULL DEFAULT 'customer',
    `status` ENUM('active', 'inactive', 'suspended') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role_status` (`role`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. customers: Customer profile details (1-to-1 with users where role='customer')
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
    `customer_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `dob` DATE NOT NULL,
    `address` VARCHAR(255) NOT NULL,
    `profile_image` VARCHAR(255) NULL DEFAULT NULL,
    `kyc_status` ENUM('pending', 'verified', 'rejected') NOT NULL DEFAULT 'pending',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`customer_id`),
    UNIQUE KEY `uq_customers_user_id` (`user_id`),
    KEY `idx_customers_kyc` (`kyc_status`),
    CONSTRAINT `fk_customers_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. employees: Staff profile details (Employee & Admin users)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `employees` (
    `employee_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `employee_code` VARCHAR(30) NOT NULL,
    `full_name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `department` VARCHAR(80) NOT NULL,
    `designation` VARCHAR(80) NOT NULL,
    `hired_at` DATE NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`employee_id`),
    UNIQUE KEY `uq_employees_user_id` (`user_id`),
    UNIQUE KEY `uq_employees_code` (`employee_code`),
    CONSTRAINT `fk_employees_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. account_requests: Individual or joint account-opening applications
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `account_requests` (
    `request_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `submitted_by_customer_id` INT UNSIGNED NOT NULL,
    `account_type` ENUM('savings', 'current') NOT NULL,
    `ownership_type` ENUM('individual', 'joint') NOT NULL DEFAULT 'individual',
    `purpose` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'rejected', 'cancelled') NOT NULL DEFAULT 'pending',
    `reviewed_by_employee_id` INT UNSIGNED NULL DEFAULT NULL,
    `decision_reason` VARCHAR(255) NULL DEFAULT NULL,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`request_id`),
    KEY `idx_account_requests_status_created` (`status`, `created_at`),
    KEY `idx_account_requests_submitted_by` (`submitted_by_customer_id`),
    KEY `idx_account_requests_reviewed_by` (`reviewed_by_employee_id`),
    CONSTRAINT `fk_account_requests_customer`
        FOREIGN KEY (`submitted_by_customer_id`) REFERENCES `customers` (`customer_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_account_requests_employee`
        FOREIGN KEY (`reviewed_by_employee_id`) REFERENCES `employees` (`employee_id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. account_request_holders: Applicants linked to an account request
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `account_request_holders` (
    `request_holder_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` INT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `requested_holder_role` ENUM('primary', 'joint') NOT NULL DEFAULT 'primary',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`request_holder_id`),
    UNIQUE KEY `uq_request_holder` (`request_id`, `customer_id`),
    KEY `idx_req_holders_customer` (`customer_id`),
    CONSTRAINT `fk_req_holders_request`
        FOREIGN KEY (`request_id`) REFERENCES `account_requests` (`request_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_req_holders_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. accounts: Bank accounts (ownership managed via account_holders, NOT here)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `accounts` (
    `account_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `request_id` INT UNSIGNED NOT NULL,
    `account_number` VARCHAR(20) NOT NULL,
    `account_type` ENUM('savings', 'current') NOT NULL,
    `ownership_type` ENUM('individual', 'joint') NOT NULL DEFAULT 'individual',
    `balance` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `status` ENUM('active', 'frozen', 'closed') NOT NULL DEFAULT 'active',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`account_id`),
    UNIQUE KEY `uq_accounts_request_id` (`request_id`),
    UNIQUE KEY `uq_accounts_account_number` (`account_number`),
    KEY `idx_accounts_status_type` (`status`, `account_type`),
    CONSTRAINT `chk_accounts_non_negative_balance` CHECK (`balance` >= 0.00),
    CONSTRAINT `fk_accounts_request`
        FOREIGN KEY (`request_id`) REFERENCES `account_requests` (`request_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. account_holders: Many-to-many bridge between customers and accounts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `account_holders` (
    `account_holder_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `account_id` INT UNSIGNED NOT NULL,
    `customer_id` INT UNSIGNED NOT NULL,
    `holder_role` ENUM('primary', 'joint') NOT NULL DEFAULT 'primary',
    `holder_status` ENUM('active', 'removed') NOT NULL DEFAULT 'active',
    `can_view` TINYINT(1) NOT NULL DEFAULT 1,
    `can_transact` TINYINT(1) NOT NULL DEFAULT 1,
    `added_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `removed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`account_holder_id`),
    UNIQUE KEY `uq_account_holder` (`account_id`, `customer_id`),
    KEY `idx_account_holders_customer_account` (`customer_id`, `account_id`),
    KEY `idx_account_holders_account_status` (`account_id`, `holder_status`),
    CONSTRAINT `fk_account_holders_account`
        FOREIGN KEY (`account_id`) REFERENCES `accounts` (`account_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_account_holders_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. transactions: Deposits, withdrawals, and atomic transfers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `transactions` (
    `transaction_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference_no` VARCHAR(40) NOT NULL,
    `transaction_type` ENUM('deposit', 'withdrawal', 'transfer') NOT NULL,
    `source_account_id` INT UNSIGNED NULL DEFAULT NULL,
    `destination_account_id` INT UNSIGNED NULL DEFAULT NULL,
    `amount` DECIMAL(15,2) NOT NULL,
    `initiated_by_user_id` INT UNSIGNED NOT NULL,
    `status` ENUM('completed', 'rejected', 'failed', 'cancelled') NOT NULL DEFAULT 'completed',
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `posted_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`transaction_id`),
    UNIQUE KEY `uq_transactions_reference_no` (`reference_no`),
    KEY `idx_transactions_source_created` (`source_account_id`, `created_at`),
    KEY `idx_transactions_dest_created` (`destination_account_id`, `created_at`),
    KEY `idx_transactions_initiated_by` (`initiated_by_user_id`),
    KEY `idx_transactions_type_status` (`transaction_type`, `status`),
    CONSTRAINT `chk_transactions_positive_amount` CHECK (`amount` > 0.00),
    CONSTRAINT `fk_transactions_source_account`
        FOREIGN KEY (`source_account_id`) REFERENCES `accounts` (`account_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_transactions_dest_account`
        FOREIGN KEY (`destination_account_id`) REFERENCES `accounts` (`account_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_transactions_initiated_by`
        FOREIGN KEY (`initiated_by_user_id`) REFERENCES `users` (`user_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. beneficiaries: Saved destination accounts owned by a specific customer
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `beneficiaries` (
    `beneficiary_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` INT UNSIGNED NOT NULL,
    `beneficiary_account_id` INT UNSIGNED NOT NULL,
    `nickname` VARCHAR(80) NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`beneficiary_id`),
    UNIQUE KEY `uq_customer_beneficiary_account` (`customer_id`, `beneficiary_account_id`),
    KEY `idx_beneficiaries_account` (`beneficiary_account_id`),
    CONSTRAINT `fk_beneficiaries_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_beneficiaries_account`
        FOREIGN KEY (`beneficiary_account_id`) REFERENCES `accounts` (`account_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. loan_applications: Simulated loan requests and employee reviews
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `loan_applications` (
    `loan_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` INT UNSIGNED NOT NULL,
    `account_id` INT UNSIGNED NOT NULL,
    `loan_type` ENUM('personal', 'education', 'business', 'vehicle') NOT NULL,
    `amount` DECIMAL(15,2) NOT NULL,
    `tenure_months` SMALLINT UNSIGNED NOT NULL,
    `purpose` VARCHAR(500) NOT NULL,
    `document_path` VARCHAR(255) NULL DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `reviewed_by_employee_id` INT UNSIGNED NULL DEFAULT NULL,
    `decision_reason` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`loan_id`),
    KEY `idx_loans_customer` (`customer_id`),
    KEY `idx_loans_account` (`account_id`),
    KEY `idx_loans_status_created` (`status`, `created_at`),
    KEY `idx_loans_reviewed_by` (`reviewed_by_employee_id`),
    CONSTRAINT `chk_loans_positive_values` CHECK (`amount` > 0.00 AND `tenure_months` > 0),
    CONSTRAINT `fk_loans_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_loans_account`
        FOREIGN KEY (`account_id`) REFERENCES `accounts` (`account_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_loans_employee`
        FOREIGN KEY (`reviewed_by_employee_id`) REFERENCES `employees` (`employee_id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 11. notifications: User alerts (created for all active joint holders on commit)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `notifications` (
    `notification_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(120) NOT NULL,
    `message` VARCHAR(500) NOT NULL,
    `type` ENUM('transaction', 'account', 'loan', 'support', 'security', 'system') NOT NULL DEFAULT 'account',
    `related_entity_type` VARCHAR(50) NULL DEFAULT NULL,
    `related_entity_id` BIGINT UNSIGNED NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`notification_id`),
    KEY `idx_notifications_user_read_created` (`user_id`, `is_read`, `created_at`),
    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 12. support_tickets: Customer support case headers
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_tickets` (
    `ticket_id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `customer_id` INT UNSIGNED NOT NULL,
    `subject` VARCHAR(150) NOT NULL,
    `category` ENUM('account', 'transaction', 'loan', 'technical', 'other') NOT NULL DEFAULT 'other',
    `status` ENUM('open', 'in_progress', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    `assigned_employee_id` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`ticket_id`),
    KEY `idx_tickets_customer` (`customer_id`),
    KEY `idx_tickets_status_created` (`status`, `created_at`),
    KEY `idx_tickets_employee` (`assigned_employee_id`),
    CONSTRAINT `fk_tickets_customer`
        FOREIGN KEY (`customer_id`) REFERENCES `customers` (`customer_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_tickets_employee`
        FOREIGN KEY (`assigned_employee_id`) REFERENCES `employees` (`employee_id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 13. support_ticket_messages: Multi-turn conversation history per ticket
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_ticket_messages` (
    `message_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `ticket_id` INT UNSIGNED NOT NULL,
    `sender_user_id` INT UNSIGNED NOT NULL,
    `message` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`message_id`),
    KEY `idx_ticket_messages_ticket_created` (`ticket_id`, `created_at`),
    KEY `idx_ticket_messages_sender` (`sender_user_id`),
    CONSTRAINT `fk_ticket_messages_ticket`
        FOREIGN KEY (`ticket_id`) REFERENCES `support_tickets` (`ticket_id`)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_ticket_messages_sender`
        FOREIGN KEY (`sender_user_id`) REFERENCES `users` (`user_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 14. audit_logs: Append-only operational accountability log
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `audit_logs` (
    `log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `actor_user_id` INT UNSIGNED NOT NULL,
    `action` VARCHAR(100) NOT NULL,
    `target_type` VARCHAR(50) NOT NULL,
    `target_id` VARCHAR(50) NULL DEFAULT NULL,
    `details` TEXT NULL DEFAULT NULL,
    `ip_address` VARCHAR(45) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`log_id`),
    KEY `idx_audit_actor_created` (`actor_user_id`, `created_at`),
    KEY `idx_audit_action` (`action`),
    KEY `idx_audit_target` (`target_type`, `target_id`),
    CONSTRAINT `fk_audit_logs_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`user_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 15. suspicious_activity_flags: Rule-based demo monitoring alerts
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `suspicious_activity_flags` (
    `flag_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `transaction_id` BIGINT UNSIGNED NOT NULL,
    `account_id` INT UNSIGNED NOT NULL,
    `rule_triggered` VARCHAR(120) NOT NULL,
    `severity` ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    `status` ENUM('open', 'reviewed', 'dismissed') NOT NULL DEFAULT 'open',
    `reviewed_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `notes` VARCHAR(255) NULL DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `reviewed_at` DATETIME NULL DEFAULT NULL,
    PRIMARY KEY (`flag_id`),
    KEY `idx_flags_status_severity_created` (`status`, `severity`, `created_at`),
    KEY `idx_flags_transaction` (`transaction_id`),
    KEY `idx_flags_account` (`account_id`),
    KEY `idx_flags_reviewed_by` (`reviewed_by_user_id`),
    CONSTRAINT `fk_flags_transaction`
        FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`transaction_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_flags_account`
        FOREIGN KEY (`account_id`) REFERENCES `accounts` (`account_id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT `fk_flags_reviewed_by`
        FOREIGN KEY (`reviewed_by_user_id`) REFERENCES `users` (`user_id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 16. system_settings: Configurable limits and monitoring thresholds
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `system_settings` (
    `setting_key` VARCHAR(80) NOT NULL,
    `setting_value` VARCHAR(255) NOT NULL,
    `description` VARCHAR(255) NULL DEFAULT NULL,
    `updated_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`setting_key`),
    KEY `idx_settings_updated_by` (`updated_by_user_id`),
    CONSTRAINT `fk_settings_updated_by`
        FOREIGN KEY (`updated_by_user_id`) REFERENCES `users` (`user_id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
