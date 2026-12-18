-- ============================================================================
-- BankSphere — Phase 2 Verification & Relationship Test Queries
-- Run after schema.sql and seed.sql to verify relationships and constraints.
-- ============================================================================

USE `banksphere`;

-- 1. Verify all 16 tables exist
SHOW TABLES;

-- 2. Verify Rahul's accessible accounts (Individual + Joint via account_holders)
SELECT
    c.full_name AS customer_name,
    a.account_number,
    a.account_type,
    a.ownership_type,
    a.balance,
    ah.holder_role,
    ah.holder_status,
    ah.can_view,
    ah.can_transact
FROM account_holders ah
JOIN customers c ON ah.customer_id = c.customer_id
JOIN accounts a ON ah.account_id = a.account_id
WHERE c.customer_id = 1 AND ah.holder_status = 'active';

-- 3. Verify all active holders of the Joint Account (BS10000003)
SELECT
    a.account_number,
    c.full_name,
    u.email,
    ah.holder_role,
    ah.can_transact
FROM accounts a
JOIN account_holders ah ON a.account_id = ah.account_id
JOIN customers c ON ah.customer_id = c.customer_id
JOIN users u ON c.user_id = u.user_id
WHERE a.account_number = 'BS10000003' AND ah.holder_status = 'active';

-- 4. Verify transactions with clear attribution (who initiated each transaction)
SELECT
    t.reference_no,
    t.transaction_type,
    src.account_number AS source_account,
    dst.account_number AS destination_account,
    t.amount,
    u.email AS initiated_by,
    t.status,
    t.created_at
FROM transactions t
LEFT JOIN accounts src ON t.source_account_id = src.account_id
LEFT JOIN accounts dst ON t.destination_account_id = dst.account_id
JOIN users u ON t.initiated_by_user_id = u.user_id
ORDER BY t.created_at ASC;

-- 5. Verify Support Ticket conversation history
SELECT
    st.ticket_id,
    st.subject,
    st.status,
    u.role AS sender_role,
    u.email AS sender_email,
    stm.message,
    stm.created_at
FROM support_tickets st
JOIN support_ticket_messages stm ON st.ticket_id = stm.ticket_id
JOIN users u ON stm.sender_user_id = u.user_id
ORDER BY stm.created_at ASC;
