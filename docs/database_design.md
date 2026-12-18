# BankSphere — Revised Database Design (16-Table Schema)

> **Educational Simulation Notice:** BankSphere is an educational digital banking simulation. All balances, accounts, loans, and transactions represent simulated demo data only.

## 1. Key Design Change: Joint Accounts & Many-to-Many Ownership

In a simple banking schema, `accounts` might store a single `customer_id`. However, BankSphere supports:
1. **Multiple accounts per customer** (e.g., one customer holding both a Savings account and a Current account).
2. **Joint accounts** (e.g., Rahul and Priya sharing one Savings account).

To model this properly in Third Normal Form (3NF):
- `accounts` does **not** contain `customer_id`.
- `account_holders` acts as a **many-to-many bridge table** connecting `customers` and `accounts`, along with per-holder permissions (`can_view`, `can_transact`) and `holder_status` (`active`, `removed`).
- Similarly, `account_request_holders` connects `customers` to `account_requests` so an applicant can apply for either an `individual` or `joint` account.

---

## 2. Revised Entity-Relationship Diagram (16 Tables)

```mermaid
erDiagram
    USERS ||--o| CUSTOMERS : "has customer profile"
    USERS ||--o| EMPLOYEES : "has staff profile"
    USERS ||--o{ TRANSACTIONS : "initiates"
    USERS ||--o{ NOTIFICATIONS : "receives"
    USERS ||--o{ SUPPORT_TICKET_MESSAGES : "sends"
    USERS ||--o{ AUDIT_LOGS : "performs"
    USERS ||--o{ SUSPICIOUS_ACTIVITY_FLAGS : "reviews"
    USERS ||--o{ SYSTEM_SETTINGS : "updates"

    CUSTOMERS ||--o{ ACCOUNT_REQUESTS : "submits"
    CUSTOMERS ||--o{ ACCOUNT_REQUEST_HOLDERS : "listed in"
    CUSTOMERS ||--o{ ACCOUNT_HOLDERS : "holds"
    CUSTOMERS ||--o{ BENEFICIARIES : "saves"
    CUSTOMERS ||--o{ LOAN_APPLICATIONS : "applies for"
    CUSTOMERS ||--o{ SUPPORT_TICKETS : "opens"

    EMPLOYEES ||--o{ ACCOUNT_REQUESTS : "reviews"
    EMPLOYEES ||--o{ LOAN_APPLICATIONS : "reviews"
    EMPLOYEES ||--o{ SUPPORT_TICKETS : "assigned to"

    ACCOUNT_REQUESTS ||--|{ ACCOUNT_REQUEST_HOLDERS : "includes applicants"
    ACCOUNT_REQUESTS ||--o| ACCOUNTS : "creates on approval"

    ACCOUNTS ||--|{ ACCOUNT_HOLDERS : "owned by holders"
    ACCOUNTS ||--o{ TRANSACTIONS : "source or destination"
    ACCOUNTS ||--o{ BENEFICIARIES : "targeted by"
    ACCOUNTS ||--o{ LOAN_APPLICATIONS : "linked to"
    ACCOUNTS ||--o{ SUSPICIOUS_ACTIVITY_FLAGS : "flagged on"

    TRANSACTIONS ||--o{ SUSPICIOUS_ACTIVITY_FLAGS : "triggers"
    SUPPORT_TICKETS ||--|{ SUPPORT_TICKET_MESSAGES : "contains replies"
```

---

## 3. Joint-Account & Concurrency Rules

- **Operating Rule:** Any active holder in `account_holders` with `holder_status = 'active'` and `can_transact = 1` can independently deposit, withdraw, or transfer funds. No second-holder approval is required.
- **Attribution:** Every transaction records `initiated_by_user_id` so statements and audit checks always show which holder performed the transaction.
- **Notifications:** After a successful commit on a joint account, separate notifications are created for **all** active holders of that account.
- **Row-Level Locking:** Every balance-changing transaction uses InnoDB transactions with `SELECT ... FOR UPDATE` (locking transfer accounts in ascending `account_id` order to avoid deadlocks).

---

## 4. Database Import & Verification Commands

Run these commands in MySQL (or phpMyAdmin) to create the database, load seed data, and verify relationships:

```bash
mysql -u root -p < database/schema.sql
mysql -u root -p < database/seed.sql
mysql -u root -p < database/test_queries.sql
```
