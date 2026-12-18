# BankSphere — Hybrid Digital Banking Management System

> **Educational Simulation Notice:** BankSphere (*"Your Money. Your Control."*) is an educational digital banking simulation built with Core PHP 8.x and MySQL 8.0 (InnoDB). All balances, deposits, withdrawals, transfers, and loans represent simulated demo data only. It does not connect to real bank accounts, UPI, or payment gateways.

---

## Key Features by Role

### 1. Customer Portal (`public/customer/`)
- **Authentication & Profile:** Self-registration, secure login/logout, password change, profile editing, and validated profile photo upload (`uploads/profiles/`).
- **Accounts & Joint Ownership:** Apply for Individual or Joint Savings/Current accounts (`open_account.php`), view held accounts & co-holders (`accounts.php`), and cancel pending requests.
- **Core Banking Operations (`banking.php`):** Simulated Deposit, Withdrawal, and atomic Account-to-Account Transfer with live account summary, saved-beneficiary quick-fill, and `SELECT ... FOR UPDATE` row locking.
- **Transactions & Statements:** Filterable/searchable transaction history (`transactions.php`) with joint-account initiator attribution, printable statements, and CSV download (`statement.php`).
- **Additional Services:** Saved beneficiaries (`beneficiaries.php`), in-app notifications (`notifications.php`), simulated loan applications with optional PDF/image upload (`loans.php`), and multi-turn support tickets (`support.php`).

### 2. Employee Operations Portal (`public/employee/`)
- **Account-Opening Queue (`account_requests.php`):** Review individual & joint applications, inspect applicant KYC, and approve (generating unique `BS100000XX` account numbers) or reject with documented reasons.
- **Account & Customer Management:** Search/filter accounts and update operational status (`active`, `frozen`, `closed`) (`accounts.php`); search customers and update KYC status (`customers.php`).
- **Loan & Support Queues:** Review simulated loan applications (`loans.php`) and respond to/resolve customer support tickets (`support.php`).

### 3. Administrator Oversight Portal (`public/admin/`)
- **Staff & User Governance:** Create bank employees and activate/deactivate staff (`employees.php`) or suspend/activate customer logins (`customers.php`).
- **System Oversight:** View system-wide accounts (`accounts.php`), immutable transactions (`transactions.php`), loans (`loans.php`), and append-only audit logs (`audit_logs.php`).
- **Monitoring & Analytics:** Review rule-based suspicious-activity flags (`monitoring.php`), view Chart.js analytics (`reports.php`), and configure transaction limits & monitoring thresholds (`settings.php`).

---

## Technology Stack
- **Backend:** Core PHP 8.x (`declare(strict_types=1);`), PDO (`ATTR_EMULATE_PREPARES => false`, `ERRMODE_EXCEPTION`)
- **Database:** MySQL 8.0 (InnoDB, 16-table 3NF schema with foreign keys and `CHECK` constraints)
- **Frontend:** HTML5, Custom CSS3 (`style.css`, `responsive.css`), Vanilla JavaScript (`main.js`, `validation.js`), Chart.js 4.x (Admin Reports)

---

## Local Setup (XAMPP / PHP 8.x + MySQL 8.0)

1. **Database Configuration:**
   - Copy `config/db_credentials.example.php` to `config/db_credentials.php` and set your MySQL host, port, username, and password.
2. **Import Schema & Seed Data:**
   ```bash
   mysql -u root -p < database/schema.sql
   mysql -u root -p < database/seed.sql
   ```
3. **Run Locally:**
   - Via XAMPP Apache (mapped to `public/`) or PHP's built-in server:
     ```bash
     php -S 127.0.0.1:8000 -t public
     ```
   - Open `http://127.0.0.1:8000/system_check.php` to verify PHP, PDO, and all 16 tables.

---

## Educational Demo Credentials (`database/seed.sql`)

| Role | Email | Password |
| :--- | :--- | :--- |
| **Administrator** | `admin@banksphere.local` | `Admin@123` |
| **Bank Employee** | `employee@banksphere.local` | `Employee@123` |
| **Customer (Rahul)** | `rahul@example.com` | `Customer@123` |
| **Customer (Priya — Joint)** | `priya@example.com` | `Customer@123` |
| **Customer (Ananya)** | `ananya@example.com` | `Customer@123` |

---

## Security & Data Integrity
- **Password Security:** `password_hash(..., PASSWORD_DEFAULT)` and constant-time `password_verify()`.
- **Session & CSRF:** `HttpOnly` & `SameSite=Lax` cookies, `session_regenerate_id(true)` on login/password change, 30-minute idle timeout, and `hash_equals()` CSRF tokens on state-changing `POST` forms.
- **RBAC:** `require_login()` and `require_role()` guards on all protected routes, returning `403 Forbidden` on role mismatch.
- **Concurrency:** Atomic InnoDB transactions with ascending `account_id` `FOR UPDATE` locking on transfers to prevent race conditions and deadlocks.
- **Upload Protection:** `uploads/.htaccess` blocks direct web/PHP execution; files are served through role-checked endpoints (`public/avatar.php`, `public/loan_doc.php`).
