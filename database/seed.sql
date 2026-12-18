-- ============================================================================
-- BankSphere — Educational Seed Data
-- Includes Admin, Employee, Customers, Individual Accounts, and a Joint Account
--
-- Demo Login Credentials (educational testing only):
--   Admin:    admin@banksphere.local    / Admin@123
--   Employee: employee@banksphere.local / Employee@123
--   Customer: rahul@example.com         / Customer@123
--   Customer: priya@example.com         / Customer@123
--   Customer: ananya@example.com        / Customer@123
-- ============================================================================

USE `banksphere`;

SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE `suspicious_activity_flags`;
TRUNCATE TABLE `audit_logs`;
TRUNCATE TABLE `support_ticket_messages`;
TRUNCATE TABLE `support_tickets`;
TRUNCATE TABLE `notifications`;
TRUNCATE TABLE `loan_applications`;
TRUNCATE TABLE `beneficiaries`;
TRUNCATE TABLE `transactions`;
TRUNCATE TABLE `account_holders`;
TRUNCATE TABLE `accounts`;
TRUNCATE TABLE `account_request_holders`;
TRUNCATE TABLE `account_requests`;
TRUNCATE TABLE `employees`;
TRUNCATE TABLE `customers`;
TRUNCATE TABLE `system_settings`;
TRUNCATE TABLE `users`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Users (IDs 1..5)
INSERT INTO `users` (`user_id`, `email`, `password_hash`, `role`, `status`) VALUES
(1, 'admin@banksphere.local', '$2y$10$w2q3k1umt4wvNd.AYfpwseaj8sGPCFJDqtmtPh7tlmXNZA4RTkt42', 'admin', 'active'),
(2, 'employee@banksphere.local', '$2y$10$PrluX0cuNWpUSPaRwlUfy.V29mnBxuTKs43NeDv8lD2I/qnrimGji', 'employee', 'active'),
(3, 'rahul@example.com', '$2y$10$zXaqiOzut6j/V7OQTH4uGOLj78FMugreCnmPmam4nvBB38KixWnQ6', 'customer', 'active'),
(4, 'priya@example.com', '$2y$10$zXaqiOzut6j/V7OQTH4uGOLj78FMugreCnmPmam4nvBB38KixWnQ6', 'customer', 'active'),
(5, 'ananya@example.com', '$2y$10$zXaqiOzut6j/V7OQTH4uGOLj78FMugreCnmPmam4nvBB38KixWnQ6', 'customer', 'active');

-- 2. Staff Profiles (IDs 1..2)
INSERT INTO `employees` (`employee_id`, `user_id`, `employee_code`, `full_name`, `phone`, `department`, `designation`, `hired_at`) VALUES
(1, 1, 'ADM001', 'Vikram Mehta', '9800000001', 'Administration', 'System Administrator', '2025-01-10'),
(2, 2, 'EMP001', 'Neha Kapoor', '9800000002', 'Retail Operations', 'Banking Officer', '2025-03-15');

-- 3. Customer Profiles (IDs 1..3)
INSERT INTO `customers` (`customer_id`, `user_id`, `full_name`, `phone`, `dob`, `address`, `kyc_status`) VALUES
(1, 3, 'Rahul Sharma', '9876543210', '2003-05-14', '42 MG Road, Pune, Maharashtra 411001', 'verified'),
(2, 4, 'Priya Sharma', '9876543211', '2004-08-22', '42 MG Road, Pune, Maharashtra 411001', 'verified'),
(3, 5, 'Ananya Verma', '9876543212', '2002-11-03', '18 Park Street, Bengaluru, Karnataka 560001', 'verified');

-- 4. System Settings
INSERT INTO `system_settings` (`setting_key`, `setting_value`, `description`, `updated_by_user_id`) VALUES
('max_single_deposit', '100000.00', 'Maximum simulated single deposit amount', 1),
('max_single_withdrawal', '50000.00', 'Maximum simulated single withdrawal amount', 1),
('max_single_transfer', '100000.00', 'Maximum simulated single transfer amount', 1),
('suspicious_amount_threshold', '45000.00', 'Single transaction amount above this triggers a demo monitoring flag', 1),
('rapid_tx_count_threshold', '5', 'Number of transactions within 10 minutes triggering a demo rapid-activity flag', 1);

-- 5. Account Requests (3 approved, 1 pending for employee review testing)
INSERT INTO `account_requests` (`request_id`, `submitted_by_customer_id`, `account_type`, `ownership_type`, `purpose`, `status`, `reviewed_by_employee_id`, `decision_reason`, `reviewed_at`) VALUES
(1, 1, 'savings', 'individual', 'Personal student savings simulation', 'approved', 2, 'Verified customer profile', '2026-12-01 10:15:00'),
(2, 3, 'current', 'individual', 'Freelance project simulation account', 'approved', 2, 'All KYC details verified', '2026-12-02 11:30:00'),
(3, 1, 'savings', 'joint', 'Shared household savings simulation with Priya', 'approved', 2, 'Both joint applicants verified', '2026-12-05 14:00:00'),
(4, 2, 'current', 'individual', 'Personal secondary account request', 'pending', NULL, NULL, NULL);

-- 6. Account Request Holders
INSERT INTO `account_request_holders` (`request_id`, `customer_id`, `requested_holder_role`) VALUES
(1, 1, 'primary'),
(2, 3, 'primary'),
(3, 1, 'primary'),
(3, 2, 'joint'),
(4, 2, 'primary');

-- 7. Accounts (NO customer_id column; ownership is in account_holders)
INSERT INTO `accounts` (`account_id`, `request_id`, `account_number`, `account_type`, `ownership_type`, `balance`, `status`) VALUES
(1, 1, 'BS10000001', 'savings', 'individual', 25000.00, 'active'),
(2, 2, 'BS10000002', 'current', 'individual', 50000.00, 'active'),
(3, 3, 'BS10000003', 'savings', 'joint', 20000.00, 'active');

-- 8. Account Holders (Rahul has 2 accounts: individual #1 + joint #3; Priya shares joint #3)
INSERT INTO `account_holders` (`account_id`, `customer_id`, `holder_role`, `holder_status`, `can_view`, `can_transact`) VALUES
(1, 1, 'primary', 'active', 1, 1),
(2, 3, 'primary', 'active', 1, 1),
(3, 1, 'primary', 'active', 1, 1),
(3, 2, 'joint', 'active', 1, 1);

-- 9. Sample Transactions (Demonstrating initiated_by_user_id on joint account)
INSERT INTO `transactions` (`transaction_id`, `reference_no`, `transaction_type`, `source_account_id`, `destination_account_id`, `amount`, `initiated_by_user_id`, `status`, `description`, `created_at`, `posted_at`) VALUES
(1, 'TXN202612010001', 'deposit', NULL, 1, 25000.00, 3, 'completed', 'Initial simulated deposit (Rahul)', '2026-12-01 10:30:00', '2026-12-01 10:30:00'),
(2, 'TXN202612020001', 'deposit', NULL, 2, 52000.00, 5, 'completed', 'Initial simulated deposit (Ananya)', '2026-12-02 12:00:00', '2026-12-02 12:00:00'),
(3, 'TXN202612050001', 'deposit', NULL, 3, 15000.00, 3, 'completed', 'Joint account opening deposit by Rahul', '2026-12-05 14:15:00', '2026-12-05 14:15:00'),
(4, 'TXN202612060001', 'deposit', NULL, 3, 5000.00, 4, 'completed', 'Joint contribution by Priya', '2026-12-06 09:45:00', '2026-12-06 09:45:00'),
(5, 'TXN202612080001', 'withdrawal', 2, NULL, 2000.00, 5, 'completed', 'Simulated ATM withdrawal', '2026-12-08 16:20:00', '2026-12-08 16:20:00');

-- 10. Beneficiaries
INSERT INTO `beneficiaries` (`customer_id`, `beneficiary_account_id`, `nickname`) VALUES
(1, 2, 'Ananya Current Account');

-- 11. Notifications (Joint account deposit #4 notifies BOTH Rahul user_id=3 and Priya user_id=4)
INSERT INTO `notifications` (`user_id`, `title`, `message`, `type`, `related_entity_type`, `related_entity_id`, `is_read`) VALUES
(3, 'Joint Account Credited', '₹5,000.00 was deposited into joint account BS10000003 by Priya Sharma.', 'transaction', 'transaction', 4, 0),
(4, 'Deposit Successful', '₹5,000.00 was deposited into joint account BS10000003.', 'transaction', 'transaction', 4, 0);

-- 12. Support Ticket + Conversation Thread
INSERT INTO `support_tickets` (`ticket_id`, `customer_id`, `subject`, `category`, `status`, `assigned_employee_id`) VALUES
(1, 1, 'Question about joint account daily limit', 'account', 'in_progress', 2);

INSERT INTO `support_ticket_messages` (`ticket_id`, `sender_user_id`, `message`) VALUES
(1, 3, 'Hi, does the transfer limit apply per joint holder or to the joint account overall?'),
(1, 2, 'Hello Rahul, in this simulation the per-transaction limit applies to each transfer submitted on the account.');

-- 13. Audit Logs & Sample Suspicious Flag (Deposit #2 >= 45,000 threshold)
INSERT INTO `audit_logs` (`actor_user_id`, `action`, `target_type`, `target_id`, `details`, `ip_address`) VALUES
(2, 'APPROVE_ACCOUNT_REQUEST', 'account_request', '3', 'Approved joint savings request #3 and created account BS10000003', '127.0.0.1');

INSERT INTO `suspicious_activity_flags` (`transaction_id`, `account_id`, `rule_triggered`, `severity`, `status`) VALUES
(2, 2, 'SINGLE_TX_EXCEEDS_THRESHOLD (45000.00)', 'medium', 'open');
