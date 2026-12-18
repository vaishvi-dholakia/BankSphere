<?php
/**
 * BankSphere — Customer Simulated Loan Applications Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/customer_service.php';
require_once __DIR__ . '/../../modules/loan_service.php';
require_once __DIR__ . '/../../modules/transaction_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile not found.');
    redirect('customer/dashboard.php');
}
$customerId = (int) $profile['customer_id'];

$accounts = get_transactable_customer_accounts($customerId);
$formData = [
    'account_id'    => (int) ($accounts[0]['account_id'] ?? 0),
    'loan_type'     => 'personal',
    'amount'        => '',
    'tenure_months' => '12',
    'purpose'       => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'account_id'    => (int) ($_POST['account_id'] ?? 0),
        'loan_type'     => trim((string) ($_POST['loan_type'] ?? 'personal')),
        'amount'        => trim((string) ($_POST['amount'] ?? '')),
        'tenure_months' => (int) ($_POST['tenure_months'] ?? 12),
        'purpose'       => trim((string) ($_POST['purpose'] ?? '')),
    ];

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit again.';
    } else {
        $res = submit_loan_application(
            (int) $user['user_id'],
            $customerId,
            $formData,
            $_FILES['document'] ?? null
        );
        if ($res['ok']) {
            set_flash('success', 'Loan application #' . $res['loan_id'] . ' submitted for employee review.');
            redirect('customer/loans.php');
        }
        $errors = $res['errors'];
    }
}

$loans = get_customer_loans($customerId);

$pageTitle = 'Loans';
$layoutMode = 'app';
$activePage = 'loans';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Apply for a Simulated Loan</h2>
            <span class="badge badge-info">Educational Demo</span>
        </div>
        <div class="card-body">
            <?php if (empty($accounts)): ?>
                <div class="empty-state">
                    <p>You need at least one active BankSphere account before applying for a simulated loan.</p>
                </div>
            <?php else: ?>
                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-error" role="alert"><span><?= e($errors['general']) ?></span></div>
                <?php endif; ?>

                <form method="POST" action="<?= e(url('customer/loans.php')) ?>" enctype="multipart/form-data" data-validate-form novalidate>
                    <?= csrf_field() ?>

                    <div class="form-group">
                        <label class="form-label" for="loanAccount">Linked Account</label>
                        <select id="loanAccount" name="account_id" class="form-control" required>
                            <?php foreach ($accounts as $acct): ?>
                                <option value="<?= e((string) $acct['account_id']) ?>"
                                        <?= (int) $formData['account_id'] === (int) $acct['account_id'] ? 'selected' : '' ?>>
                                    <?= e($acct['account_number']) ?> (<?= e(ucfirst($acct['account_type'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['account_id'])): ?><span class="form-error"><?= e($errors['account_id']) ?></span><?php endif; ?>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label class="form-label" for="loanType">Loan Type</label>
                            <select id="loanType" name="loan_type" class="form-control" required>
                                <?php foreach (['personal' => 'Personal', 'education' => 'Education', 'business' => 'Business', 'vehicle' => 'Vehicle'] as $k => $label): ?>
                                    <option value="<?= e($k) ?>" <?= $formData['loan_type'] === $k ? 'selected' : '' ?>><?= e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="loanTenure">Tenure (Months)</label>
                            <input type="number"
                                   id="loanTenure"
                                   name="tenure_months"
                                   min="1"
                                   max="360"
                                   class="form-control numeric <?= isset($errors['tenure_months']) ? 'is-invalid' : '' ?>"
                                   value="<?= e((string) $formData['tenure_months']) ?>"
                                   required>
                            <?php if (isset($errors['tenure_months'])): ?><span class="form-error"><?= e($errors['tenure_months']) ?></span><?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="loanAmount">Requested Amount (<?= e(CURRENCY_SYMBOL) ?>)</label>
                        <input type="number"
                               id="loanAmount"
                               name="amount"
                               step="0.01"
                               min="1"
                               class="form-control numeric <?= isset($errors['amount']) ? 'is-invalid' : '' ?>"
                               value="<?= e((string) $formData['amount']) ?>"
                               placeholder="50000.00"
                               required>
                        <?php if (isset($errors['amount'])): ?><span class="form-error"><?= e($errors['amount']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="loanPurpose">Purpose</label>
                        <textarea id="loanPurpose"
                                  name="purpose"
                                  rows="3"
                                  maxlength="500"
                                  class="form-control <?= isset($errors['purpose']) ? 'is-invalid' : '' ?>"
                                  required><?= e($formData['purpose']) ?></textarea>
                        <?php if (isset($errors['purpose'])): ?><span class="form-error"><?= e($errors['purpose']) ?></span><?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="loanDoc">Supporting Document (Optional PDF/JPG/PNG, max 5 MB)</label>
                        <input type="file"
                               id="loanDoc"
                               name="document"
                               class="form-control <?= isset($errors['document']) ? 'is-invalid' : '' ?>"
                               accept="application/pdf,image/jpeg,image/png">
                        <?php if (isset($errors['document'])): ?><span class="form-error"><?= e($errors['document']) ?></span><?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">Submit Loan Application</button>
                </form>
            <?php endif; ?>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">My Loan Applications (<?= e((string) count($loans)) ?>)</h2>
        </div>
        <div class="card-body">
            <?php if (empty($loans)): ?>
                <div class="empty-state"><p>No loan applications submitted yet.</p></div>
            <?php else: ?>
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Type &amp; Account</th>
                                <th>Amount</th>
                                <th>Status</th>
                                <th>Decision Note</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($loans as $l): ?>
                                <?php
                                $badge = match ($l['status']) {
                                    'approved' => 'badge-success',
                                    'rejected' => 'badge-error',
                                    default    => 'badge-warning',
                                };
                                ?>
                                <tr>
                                    <td class="numeric">#<?= e((string) $l['loan_id']) ?></td>
                                    <td>
                                        <?= e(ucfirst($l['loan_type'])) ?> (<?= e((string) $l['tenure_months']) ?>m)
                                        <br><small class="text-muted numeric"><?= e($l['account_number']) ?></small>
                                    </td>
                                    <td class="numeric"><?= e(format_currency($l['amount'])) ?></td>
                                    <td><span class="badge <?= e($badge) ?>"><?= e(ucfirst($l['status'])) ?></span></td>
                                    <td>
                                        <small class="text-muted"><?= e($l['decision_reason'] ?: 'Pending review') ?></small>
                                        <?php if (!empty($l['document_path'])): ?>
                                            <br><a href="<?= e(url('loan_doc.php?loan_id=' . $l['loan_id'])) ?>" target="_blank">View Doc</a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
