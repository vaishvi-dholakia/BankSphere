# BankSphere — Hybrid Digital Banking Management System

> **Educational Simulation Notice:** BankSphere (*"Your Money. Your Control."*) is an educational, simulated Hybrid Digital Banking Management System built with **Core PHP 8.x** and **MySQL 8.0 (InnoDB)**. All balances, deposits, withdrawals, transfers, KYC documents, and loans represent simulated demo data inside a local MySQL database. It does not connect to real bank networks, UPI, or payment gateways.

---

## 1. Project Concept & Hybrid Architecture

A real-world bank operates two interconnected sides:
1. **Customer Self-Service Portal** — where end-users manage profiles, upload KYC documents, open individual or joint accounts, perform transactions, and view statements.
2. **Internal Operations & Governance Portal** — where **Bank Employees** verify KYC, approve/reject account & loan applications, and **Administrators** oversee staff, system limits, audit logs, and rule-based suspicious-activity monitoring.

BankSphere simulates both sides inside one cohesive **3-Tier Monolithic Web Architecture**:
- **Presentation Tier:** Semantic HTML5, Custom CSS3 (`style.css`, `responsive.css`), Vanilla JavaScript (`main.js`, `validation.js`), and Chart.js 4.x (Admin Analytics).
- **Application Tier:** Core PHP 8.x (`declare(strict_types=1);`) organized into:
  - `public/` — Role-guarded entry pages (`customer/`, `employee/`, `admin/`) and public auth pages (`index.php`, `login.php`, `register.php`).
  - `includes/` — Shared layout (`header.php`, `sidebar.php`, `footer.php`), `auth_guard.php`, `session.php`, and `helpers.php`.
  - `modules/` — Reusable backend business-logic services (`auth_service.php`, `customer_service.php`, `account_service.php`, `transaction_service.php`, `loan_service.php`, `beneficiary_service.php`, `notification_service.php`, `admin_service.php`, `audit_service.php`).
- **Data Tier:** MySQL 8.0 (InnoDB) with 16 normalized tables, foreign keys, `CHECK` constraints, and row-level locking.

**Request Lifecycle (PRG Pattern):**
`Browser (GET/POST + CSRF) → Apache/PHP → Auth & Role Guard → Service Validation → PDO Prepared Statement → MySQL InnoDB → Escaped HTML / Redirect`

---

## 2. Technology Stack & Reasoning

| Layer | Technology | Why It Was Chosen |
| :--- | :--- | :--- |
| **Backend** | Core PHP 8.x | Runs natively in XAMPP; makes every SQL query, session check, and redirect transparent without framework abstraction. |
| **Database Driver** | PDO (`ATTR_EMULATE_PREPARES => false`) | Named parameters, native prepared statements, and `PDOException` try/catch blocks pair cleanly with `beginTransaction()` / `rollBack()` for atomic transfers. |
| **Database Engine** | MySQL 8.0 (InnoDB) | Supports ACID transactions, foreign keys, and `SELECT ... FOR UPDATE` row-level locking. |
| **Frontend** | HTML5, Custom CSS3, Vanilla JS | Clean Flexbox/Grid layout, tabular-nums for financial alignment, and lightweight DOM interactions without heavy frameworks. |
| **Analytics** | Chart.js 4.x | Lightweight `<canvas>` charts for Admin transaction volume and account breakdown reports. |

---

## 3. Software Engineering Principles Applied

| Principle | How It Is Applied in BankSphere |
| :--- | :--- |
| **SDLC** | Built sequentially from Planning → 3NF Database Design → UI Foundation → Auth/RBAC → Core Modules → Testing & Documentation. |
| **Modularity** | Domain logic is isolated in `modules/*_service.php` with zero HTML output. |
| **Separation of Concerns** | SQL/business rules in `modules/`, styling in `public/assets/css/`, client behavior in `public/assets/js/`, and views in `public/`. |
| **DRY (Don't Repeat Yourself)** | Shared `header.php`, `sidebar.php`, `auth_guard.php`, `csrf_field()`, `e()`, and `format_currency()`. |
| **KISS (Keep It Simple)** | Plain PDO queries, straightforward functions, and explicit `require_role()` guards. |
| **Database Normalization (3NF)** | Role-based table separation (`users`, `customers`, `employees`) and many-to-many `account_holders` bridge table for joint accounts. |
| **Security & Data Integrity** | Prepared statements, `password_hash()`, CSRF tokens, `FOR UPDATE` locking, and append-only `audit_logs`. |

---

## 4. Key Features by Role

### Customer Portal (`public/customer/`)
- **2-Step Onboarding & Auth:** Minimalist 2-step registration (`register.php`), login (`login.php`), logout (`logout.php`), and password change (`change_password.php`).
- **Profile & KYC Upload (`profile.php`):** Edit personal details, upload a profile photo (`uploads/profiles/`), and upload a simulated KYC ID proof (`uploads/kyc_docs/`, PDF/JPG/PNG) for employee review.
- **Individual & Joint Accounts (`open_account.php`, `accounts.php`):** Apply for Savings or Current accounts (Individual or Joint with another registered customer), view held accounts & co-holders, and cancel pending requests.
- **Core Banking (`banking.php`):** 3-tab interface (**Deposit | Withdraw | Transfer**) with live Selected Account Summary, saved-beneficiary quick-fill, configurable limits, and atomic `FOR UPDATE` balance updates.
- **Transactions & Statements (`transactions.php`, `statement.php`):** Filterable/searchable history with joint-account initiator attribution, printable statements (`window.print()`), and **CSV download**.
- **Beneficiaries, Loans & Notifications:** Manage saved recipients (`beneficiaries.php`), apply for simulated loans with optional supporting documents (`loans.php`), and track in-app alerts (`notifications.php`).

### Employee Operations Portal (`public/employee/`)
- **2-Step Account & KYC Review (`account_requests.php`):**
  - **Step 1 (KYC Verification):** Inspect uploaded KYC documents (`kyc_doc.php`), **Verify KYC**, **Reject KYC** with a discrepancy reason, or **Notify Customer to Upload KYC** if missing.
  - **Step 2 (Account-Opening Decision):** Approve (generating a unique `BS100000XX` account number) or reject with a documented reason.
- **Account & Customer Management (`accounts.php`, `customers.php`):** Search accounts, update account status (`active`, `frozen`, `closed` with ₹0 balance check), and manage customer KYC status.
- **Loan Review (`loans.php`):** Inspect loan applications and supporting documents (`loan_doc.php`) and approve/reject with a required reason.

### Administrator Oversight Portal (`public/admin/`)
- **Staff & User Governance (`employees.php`, `customers.php`):** Create new bank employees and activate/deactivate staff or suspend/activate customer logins.
- **System-Wide Oversight (`accounts.php`, `transactions.php`, `loans.php`, `audit_logs.php`):** View all accounts, immutable transaction ledger, loan applications, and append-only audit logs.
- **Activity Monitoring & Analytics (`monitoring.php`, `reports.php`, `settings.php`):** Review rule-based suspicious-activity flags (`SINGLE_TX_EXCEEDS_THRESHOLD`, `RAPID_TX_ACTIVITY`), view Chart.js analytics, and configure transaction/monitoring limits in `system_settings`.

---

## 5. Security & Concurrency Highlights

- **Password Security:** `password_hash(..., PASSWORD_DEFAULT)` and constant-time `password_verify()` with automatic `password_needs_rehash()`.
- **Session & CSRF Hardening:** `HttpOnly` & `SameSite=Lax` cookies, `session_regenerate_id(true)` on login/password change, 30-minute idle timeout, live DB `users.status` re-verification, and `hash_equals()` CSRF validation on all `POST` forms.
- **RBAC:** `require_login()` and `require_role()` guards on all protected routes, returning `HTTP 403 Forbidden` on role mismatch.
- **Deadlock-Free Atomic Transfers:** `perform_transfer()` locks source and destination rows in ascending `account_id` order (`SELECT ... FOR UPDATE`) inside an InnoDB transaction.
- **Upload Protection:** `uploads/.htaccess` blocks direct web/PHP execution; files are validated via `finfo` MIME inspection and served only through role-checked endpoints (`avatar.php`, `kyc_doc.php`, `loan_doc.php`).

---

## 6. Local Setup (XAMPP / PHP 8.x + MySQL 8.0)

1. **Configure Database Credentials:**
   - Copy `config/db_credentials.example.php` to `config/db_credentials.php` and set your MySQL host, port, username, and password.
2. **Import Schema & Initial Staff/Settings:**
   ```bash
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/seed.sql
   ```
3. **Run Locally:**
   - Open via XAMPP Apache (`http://localhost/BankSphere/public/`) or PHP's built-in server:
     ```bash
     php -S 127.0.0.1:8000 -t public
     ```
   - Visit `system_check.php` to verify PHP 8.x, PDO_MySQL, and all 16 database tables.
