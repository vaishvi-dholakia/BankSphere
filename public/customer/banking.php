<?php
/**
 * BankSphere — Customer Banking Operations (Deposit | Withdraw | Transfer)
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/customer_service.php';
require_once __DIR__ . '/../../modules/transaction_service.php';

$user = require_role('customer');
$pdo = get_db();

$profile = get_customer_profile_by_user_id((int) $user['user_id']);
if (!$profile) {
    set_flash('error', 'Customer profile not found.');
    redirect('customer/dashboard.php');
}
$customerId = (int) $profile['customer_id'];

$allowedTabs = ['deposit', 'withdraw', 'transfer'];
$activeTab = $_GET['tab'] ?? ($_POST['operation'] ?? 'deposit');
if (!in_array($activeTab, $allowedTabs, true)) {
    $activeTab = 'deposit';
}

$accounts = get_transactable_customer_accounts($customerId);
$beneficiaries = get_customer_beneficiaries_for_transfer($customerId);
$limits = get_banking_limits($pdo);

$formData = [
    'account_id'                 => (int) ($_GET['account_id'] ?? ($accounts[0]['account_id'] ?? 0)),
    'destination_account_number' => '',
    'amount'                     => '',
    'description'                => '',
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $operation = trim((string) ($_POST['operation'] ?? 'deposit'));
    if (!in_array($operation, $allowedTabs, true)) {
        $operation = 'deposit';
    }
    $activeTab = $operation;

    $formData = [
        'account_id'                 => (int) ($_POST['account_id'] ?? 0),
        'destination_account_number' => trim((string) ($_POST['destination_account_number'] ?? '')),
        'amount'                     => trim((string) ($_POST['amount'] ?? '')),
        'description'                => trim((string) ($_POST['description'] ?? '')),
    ];

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit the form again.';
    } else {
        if ($operation === 'deposit') {
            $res = perform_deposit(
                (int) $user['user_id'],
                $customerId,
                (string) $profile['full_name'],
                $formData['account_id'],
                $formData['amount'],
                $formData['description']
            );
            $successLabel = 'Simulated deposit';
        } elseif ($operation === 'withdraw') {
            $res = perform_withdrawal(
                (int) $user['user_id'],
                $customerId,
                (string) $profile['full_name'],
                $formData['account_id'],
                $formData['amount'],
                $formData['description']
            );
            $successLabel = 'Simulated withdrawal';
        } else {
            $res = perform_transfer(
                (int) $user['user_id'],
                $customerId,
                (string) $profile['full_name'],
                $formData['account_id'],
                $formData['destination_account_number'],
                $formData['amount'],
                $formData['description']
            );
            $successLabel = 'Simulated transfer';
        }

        if ($res['ok']) {
            set_flash('success', $successLabel . ' completed! Reference: ' . $res['reference_no']);
            redirect('customer/banking.php?tab=' . urlencode($activeTab) . '&account_id=' . $formData['account_id']);
        }

        $errors = $res['errors'];
    }
}

$activeLimit = match ($activeTab) {
    'withdraw' => (float) $limits['max_single_withdrawal'],
    'transfer' => (float) $limits['max_single_transfer'],
    default    => (float) $limits['max_single_deposit'],
};

$pageTitle = 'Banking Operations';
$layoutMode = 'app';
$activePage = 'banking';
$navBadges = get_customer_nav_badges($pdo, (int) $user['user_id']);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="tabs-bar" role="tablist" aria-label="Banking Operations">
    <a href="<?= e(url('customer/banking.php?tab=deposit')) ?>"
       class="tab-link <?= $activeTab === 'deposit' ? 'is-active' : '' ?>">Deposit</a>
    <a href="<?= e(url('customer/banking.php?tab=withdraw')) ?>"
       class="tab-link <?= $activeTab === 'withdraw' ? 'is-active' : '' ?>">Withdraw</a>
    <a href="<?= e(url('customer/banking.php?tab=transfer')) ?>"
       class="tab-link <?= $activeTab === 'transfer' ? 'is-active' : '' ?>">Transfer</a>
</div>

<?php if (empty($accounts)): ?>
    <div class="card">
        <div class="card-body">
            <div class="empty-state">
                <p>You do not have any active, transactable BankSphere accounts yet.</p>
                <a href="<?= e(url('customer/open_account.php')) ?>" class="btn btn-primary btn-sm">Apply for an Account</a>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="grid-2">
        <div class="card">
            <div class="card-header">
                <h2 class="card-title">
                    <?= e(match ($activeTab) {
                        'withdraw' => 'Simulated Withdrawal',
                        'transfer' => 'Atomic Account-to-Account Transfer',
                        default    => 'Simulated Deposit',
                    }) ?>
                </h2>
                <span class="badge badge-info">Educational Demo</span>
            </div>
            <div class="card-body">
                <?php if (!empty($errors['general'])): ?>
                    <div class="alert alert-error" role="alert">
                        <span><?= e($errors['general']) ?></span>
                    </div>
                <?php endif; ?>

                <form method="POST"
                      action="<?= e(url('customer/banking.php?tab=' . urlencode($activeTab))) ?>"
                      data-confirm="Confirm this simulated <?= e($activeTab) ?> operation?"
                      data-validate-form
                      novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="operation" value="<?= e($activeTab) ?>">

                    <div class="form-group">
                        <label class="form-label" for="bankingAccountSelect">
                            <?= $activeTab === 'deposit' ? 'Target Account' : 'Source Account' ?>
                        </label>
                        <select id="bankingAccountSelect"
                                name="account_id"
                                class="form-control <?= isset($errors['account_id']) || isset($errors['source_account_id']) ? 'is-invalid' : '' ?>"
                                required>
                            <?php foreach ($accounts as $acct): ?>
                                <option value="<?= e((string) $acct['account_id']) ?>"
                                        data-number="<?= e($acct['account_number']) ?>"
                                        data-type="<?= e(ucfirst($acct['account_type'])) ?>"
                                        data-ownership="<?= e(ucfirst($acct['ownership_type'])) ?>"
                                        data-balance="<?= e(format_currency($acct['balance'])) ?>"
                                        data-status="<?= e(ucfirst($acct['status'])) ?>"
                                        <?= (int) $formData['account_id'] === (int) $acct['account_id'] ? 'selected' : '' ?>>
                                    <?= e($acct['account_number']) ?> &mdash; <?= e(ucfirst($acct['account_type'])) ?> (<?= e(format_currency($acct['balance'])) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (isset($errors['account_id'])): ?>
                            <span class="form-error"><?= e($errors['account_id']) ?></span>
                        <?php elseif (isset($errors['source_account_id'])): ?>
                            <span class="form-error"><?= e($errors['source_account_id']) ?></span>
                        <?php endif; ?>
                    </div>

                    <?php if ($activeTab === 'transfer'): ?>
                        <?php if (!empty($beneficiaries)): ?>
                            <div class="form-group">
                                <label class="form-label" for="beneficiaryQuickPick">Saved Beneficiary (Optional)</label>
                                <select id="beneficiaryQuickPick" class="form-control">
                                    <option value="">-- Choose a saved beneficiary or enter manually --</option>
                                    <?php foreach ($beneficiaries as $b): ?>
                                        <option value="<?= e($b['account_number']) ?>">
                                            <?= e($b['nickname']) ?> (<?= e($b['account_number']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label class="form-label" for="destAccountNumber">Destination Account Number</label>
                            <input type="text"
                                   id="destAccountNumber"
                                   name="destination_account_number"
                                   class="form-control numeric <?= isset($errors['destination_account_number']) ? 'is-invalid' : '' ?>"
                                   value="<?= e($formData['destination_account_number']) ?>"
                                   placeholder="e.g. BS10000002"
                                   maxlength="20"
                                   required>
                            <?php if (isset($errors['destination_account_number'])): ?>
                                <span class="form-error"><?= e($errors['destination_account_number']) ?></span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="form-group">
                        <label class="form-label" for="txAmount">Amount (<?= e(CURRENCY_SYMBOL) ?>)</label>
                        <input type="number"
                               id="txAmount"
                               name="amount"
                               step="0.01"
                               min="0.01"
                               max="<?= e((string) $activeLimit) ?>"
                               class="form-control numeric <?= isset($errors['amount']) ? 'is-invalid' : '' ?>"
                               value="<?= e($formData['amount']) ?>"
                               placeholder="0.00"
                               required>
                        <?php if (isset($errors['amount'])): ?>
                            <span class="form-error"><?= e($errors['amount']) ?></span>
                        <?php else: ?>
                            <small class="form-hint">Max single <?= e($activeTab) ?> limit: <span class="numeric"><?= e(format_currency($activeLimit)) ?></span></small>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="txDescription">Remark / Description (Optional)</label>
                        <input type="text"
                               id="txDescription"
                               name="description"
                               class="form-control <?= isset($errors['description']) ? 'is-invalid' : '' ?>"
                               value="<?= e($formData['description']) ?>"
                               maxlength="255"
                               placeholder="e.g. Monthly savings or rent simulation">
                        <?php if (isset($errors['description'])): ?>
                            <span class="form-error"><?= e($errors['description']) ?></span>
                        <?php endif; ?>
                    </div>

                    <button type="submit" class="btn btn-primary">
                        <?= e(match ($activeTab) {
                            'withdraw' => 'Confirm Simulated Withdrawal',
                            'transfer' => 'Confirm Atomic Transfer',
                            default    => 'Confirm Simulated Deposit',
                        }) ?>
                    </button>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h2 class="card-title">Selected Account Summary</h2>
                <span class="badge badge-success" id="summaryStatus">Active</span>
            </div>
            <div class="card-body">
                <div class="table-wrapper">
                    <table class="data-table">
                        <tbody>
                            <tr>
                                <th>Account Number</th>
                                <td class="numeric"><strong id="summaryNumber">&mdash;</strong></td>
                            </tr>
                            <tr>
                                <th>Type &amp; Ownership</th>
                                <td id="summaryType">&mdash;</td>
                            </tr>
                            <tr>
                                <th>Current Simulated Balance</th>
                                <td class="numeric"><strong id="summaryBalance">&mdash;</strong></td>
                            </tr>
                            <tr>
                                <th>Single <?= e(ucfirst($activeTab)) ?> Limit</th>
                                <td class="numeric"><?= e(format_currency($activeLimit)) ?></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <p class="text-muted" style="margin-top: 1rem; font-size: 0.85rem;">
                    All operations run inside an InnoDB database transaction with row-level locking
                    (<code>SELECT ... FOR UPDATE</code>). Joint account transactions notify all active holders.
                </p>
            </div>
        </div>
    </div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const accountSelect = document.getElementById('bankingAccountSelect');
    const summaryNumber = document.getElementById('summaryNumber');
    const summaryType = document.getElementById('summaryType');
    const summaryBalance = document.getElementById('summaryBalance');
    const summaryStatus = document.getElementById('summaryStatus');

    function syncAccountSummary() {
        if (!accountSelect) return;
        const opt = accountSelect.options[accountSelect.selectedIndex];
        if (!opt) return;
        if (summaryNumber) summaryNumber.textContent = opt.dataset.number || '—';
        if (summaryType) summaryType.textContent = (opt.dataset.type || '') + ' (' + (opt.dataset.ownership || '') + ')';
        if (summaryBalance) summaryBalance.textContent = opt.dataset.balance || '—';
        if (summaryStatus) summaryStatus.textContent = opt.dataset.status || 'Active';
    }

    if (accountSelect) {
        accountSelect.addEventListener('change', syncAccountSummary);
        syncAccountSummary();
    }

    const benPick = document.getElementById('beneficiaryQuickPick');
    const destInput = document.getElementById('destAccountNumber');
    if (benPick && destInput) {
        benPick.addEventListener('change', () => {
            if (benPick.value) {
                destInput.value = benPick.value;
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
