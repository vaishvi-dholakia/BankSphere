<?php
/**
 * BankSphere — Simulated Loan Application & Employee Review Service
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/audit_service.php';
require_once __DIR__ . '/notification_service.php';

/**
 * Submits a simulated loan application for a customer's active account.
 *
 * @param array{account_id: int, loan_type: string, amount: string, tenure_months: int, purpose: string} $input
 * @param array<string, mixed>|null $uploadedFile
 * @return array{ok: bool, errors: array<string, string>, loan_id: ?int}
 */
function submit_loan_application(int $actorUserId, int $customerId, array $input, ?array $uploadedFile = null): array
{
    $accountId    = (int) ($input['account_id'] ?? 0);
    $loanType     = trim((string) ($input['loan_type'] ?? ''));
    $rawAmount    = trim((string) ($input['amount'] ?? ''));
    $tenureMonths = (int) ($input['tenure_months'] ?? 0);
    $purpose      = trim((string) ($input['purpose'] ?? ''));

    $errors = [];

    if ($accountId <= 0) {
        $errors['account_id'] = 'Please select an active linked account.';
    }
    if (!in_array($loanType, ['personal', 'education', 'business', 'vehicle'], true)) {
        $errors['loan_type'] = 'Please select a valid loan type.';
    }
    if ($rawAmount === '' || !preg_match('/^\d+(?:\.\d{1,2})?$/', $rawAmount) || (float) $rawAmount <= 0.00) {
        $errors['amount'] = 'Please enter a valid positive loan amount.';
    } elseif ((float) $rawAmount > 5000000.00) {
        $errors['amount'] = 'Simulated loan amount cannot exceed ₹50,00,000.00.';
    }
    if ($tenureMonths < 1 || $tenureMonths > 360) {
        $errors['tenure_months'] = 'Tenure must be between 1 and 360 months.';
    }
    if ($purpose === '' || mb_strlen($purpose) < 10 || mb_strlen($purpose) > 500) {
        $errors['purpose'] = 'Please describe the loan purpose in 10 to 500 characters.';
    }

    $pdo = get_db();
    if (!isset($errors['account_id'])) {
        $acctCheck = $pdo->prepare(
            'SELECT 1
             FROM account_holders ah
             INNER JOIN accounts a ON a.account_id = ah.account_id
             WHERE ah.customer_id = :cid AND ah.account_id = :aid AND ah.holder_status = "active" AND a.status = "active"
             LIMIT 1'
        );
        $acctCheck->execute([':cid' => $customerId, ':aid' => $accountId]);
        if (!$acctCheck->fetch()) {
            $errors['account_id'] = 'Selected account must be an active account you hold.';
        }
    }

    $docFilename = null;
    $hasUpload = is_array($uploadedFile) && isset($uploadedFile['error']) && (int) $uploadedFile['error'] !== UPLOAD_ERR_NO_FILE;

    if ($hasUpload) {
        if ((int) $uploadedFile['error'] !== UPLOAD_ERR_OK) {
            $errors['document'] = 'Supporting document upload failed.';
        } else {
            $size = (int) ($uploadedFile['size'] ?? 0);
            $tmpName = (string) ($uploadedFile['tmp_name'] ?? '');
            if ($size <= 0 || $size > 5 * 1024 * 1024) {
                $errors['document'] = 'Supporting document must be smaller than 5 MB.';
            } elseif ($tmpName === '' || !is_uploaded_file($tmpName)) {
                $errors['document'] = 'Invalid uploaded document.';
            } else {
                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime = (string) $finfo->file($tmpName);
                $allowedMimes = [
                    'application/pdf' => 'pdf',
                    'image/jpeg'      => 'jpg',
                    'image/png'       => 'png',
                ];
                if (!isset($allowedMimes[$mime])) {
                    $errors['document'] = 'Only PDF, JPG, or PNG supporting documents are allowed.';
                } else {
                    $docFilename = sprintf('loan_%d_%s.%s', $customerId, bin2hex(random_bytes(8)), $allowedMimes[$mime]);
                }
            }
        }
    }

    if (!empty($errors)) {
        return ['ok' => false, 'errors' => $errors, 'loan_id' => null];
    }

    if ($docFilename !== null) {
        $docsDir = UPLOAD_PATH . DIRECTORY_SEPARATOR . 'loan_docs';
        if (!is_dir($docsDir)) {
            mkdir($docsDir, 0755, true);
        }
        if (!move_uploaded_file((string) $uploadedFile['tmp_name'], $docsDir . DIRECTORY_SEPARATOR . $docFilename)) {
            return ['ok' => false, 'errors' => ['document' => 'Could not save supporting document.'], 'loan_id' => null];
        }
    }

    $amountFormatted = number_format(round((float) $rawAmount, 2), 2, '.', '');
    $stmt = $pdo->prepare(
        'INSERT INTO loan_applications (customer_id, account_id, loan_type, amount, tenure_months, purpose, document_path, status)
         VALUES (:cid, :aid, :type, :amt, :tenure, :purpose, :doc, "pending")'
    );
    $stmt->execute([
        ':cid'     => $customerId,
        ':aid'     => $accountId,
        ':type'    => $loanType,
        ':amt'     => $amountFormatted,
        ':tenure'  => $tenureMonths,
        ':purpose' => $purpose,
        ':doc'     => $docFilename,
    ]);
    $loanId = (int) $pdo->lastInsertId();

    create_notification(
        $pdo,
        $actorUserId,
        'Loan Application Submitted',
        sprintf('Your %s loan request (#%d) for ₹%s is pending employee review.', ucfirst($loanType), $loanId, number_format((float) $amountFormatted, 2)),
        'loan',
        'loan_application',
        $loanId
    );

    log_audit_event($pdo, $actorUserId, 'SUBMIT_LOAN_APPLICATION', 'loan_application', $loanId, sprintf('Submitted %s loan for ₹%s', $loanType, $amountFormatted));

    return ['ok' => true, 'errors' => [], 'loan_id' => $loanId];
}

/**
 * Lists loan applications for a customer.
 *
 * @return array<int, array<string, mixed>>
 */
function get_customer_loans(int $customerId): array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT l.*, a.account_number
         FROM loan_applications l
         INNER JOIN accounts a ON a.account_id = l.account_id
         WHERE l.customer_id = :cid
         ORDER BY l.created_at DESC, l.loan_id DESC'
    );
    $stmt->execute([':cid' => $customerId]);
    return $stmt->fetchAll();
}

/**
 * Lists loan applications for Employee/Admin review.
 *
 * @return array<int, array<string, mixed>>
 */
function get_loans_for_staff(string $statusFilter = 'pending'): array
{
    $pdo = get_db();
    $sql = 'SELECT l.*, a.account_number, a.balance AS account_balance,
                   c.full_name AS customer_name, c.kyc_status, u.email AS customer_email
            FROM loan_applications l
            INNER JOIN accounts a ON a.account_id = l.account_id
            INNER JOIN customers c ON c.customer_id = l.customer_id
            INNER JOIN users u ON u.user_id = c.user_id
            WHERE 1=1';
    $params = [];

    if (in_array($statusFilter, ['pending', 'approved', 'rejected'], true)) {
        $sql .= ' AND l.status = :status';
        $params[':status'] = $statusFilter;
    }

    $sql .= ' ORDER BY FIELD(l.status, "pending", "approved", "rejected"), l.created_at DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/**
 * Fetches a single loan application by ID.
 */
function get_loan_by_id(int $loanId): ?array
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT l.*, a.account_number, c.user_id AS customer_user_id, c.full_name AS customer_name
         FROM loan_applications l
         INNER JOIN accounts a ON a.account_id = l.account_id
         INNER JOIN customers c ON c.customer_id = l.customer_id
         WHERE l.loan_id = :id
         LIMIT 1'
    );
    $stmt->execute([':id' => $loanId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Approves or rejects a pending loan application (simulated decision only; no disbursement).
 *
 * @return array{ok: bool, error: ?string}
 */
function review_loan_application(int $employeeUserId, int $employeeId, int $loanId, string $decision, string $reason): array
{
    $reason = trim($reason);
    if (!in_array($decision, ['approved', 'rejected'], true)) {
        return ['ok' => false, 'error' => 'Invalid decision selected.'];
    }
    if ($reason === '' || mb_strlen($reason) < 5 || mb_strlen($reason) > 255) {
        return ['ok' => false, 'error' => 'Please provide a decision reason (5 to 255 characters).'];
    }

    $pdo = get_db();
    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT l.loan_id, l.loan_type, l.amount, l.status, c.user_id AS customer_user_id
             FROM loan_applications l
             INNER JOIN customers c ON c.customer_id = l.customer_id
             WHERE l.loan_id = :id
             FOR UPDATE'
        );
        $stmt->execute([':id' => $loanId]);
        $loan = $stmt->fetch();

        if (!$loan) {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'Loan application not found.'];
        }
        if ($loan['status'] !== 'pending') {
            $pdo->rollBack();
            return ['ok' => false, 'error' => 'This loan application has already been reviewed.'];
        }

        $upd = $pdo->prepare(
            'UPDATE loan_applications
             SET status = :status, reviewed_by_employee_id = :eid, decision_reason = :reason, reviewed_at = NOW()
             WHERE loan_id = :id'
        );
        $upd->execute([
            ':status' => $decision,
            ':eid'    => $employeeId,
            ':reason' => $reason,
            ':id'     => $loanId,
        ]);

        create_notification(
            $pdo,
            (int) $loan['customer_user_id'],
            'Loan Application ' . ucfirst($decision),
            sprintf('Your %s loan application (#%d) was %s. Reason: %s', ucfirst($loan['loan_type']), $loanId, $decision, $reason),
            'loan',
            'loan_application',
            $loanId
        );

        log_audit_event(
            $pdo,
            $employeeUserId,
            $decision === 'approved' ? 'APPROVE_LOAN' : 'REJECT_LOAN',
            'loan_application',
            $loanId,
            sprintf('%s loan #%d: %s', ucfirst($decision), $loanId, $reason)
        );

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('BankSphere review loan failed: ' . $e->getMessage());
        return ['ok' => false, 'error' => 'Unable to review loan application right now.'];
    }
}
