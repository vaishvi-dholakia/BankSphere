<?php
/**
 * BankSphere — Employee Customers Directory & KYC Verification Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/customer_service.php';
require_once __DIR__ . '/../../modules/account_service.php';

$user = require_role('employee');
$pdo = get_db();

$query     = trim((string) ($_GET['q'] ?? ''));
$kycFilter = trim((string) ($_GET['kyc'] ?? ''));
$viewId    = isset($_GET['customer_id']) ? (int) $_GET['customer_id'] : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['customer_id'], $_POST['kyc_status'])) {
    $postCustomerId = (int) $_POST['customer_id'];
    $newKycStatus   = trim((string) $_POST['kyc_status']);

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Your security token expired. Please try again.');
    } else {
        $res = update_customer_kyc_status((int) $user['user_id'], $postCustomerId, $newKycStatus);
        if ($res['ok']) {
            set_flash('success', 'Customer KYC status updated to ' . ucfirst($newKycStatus) . '.');
        } else {
            set_flash('error', $res['error'] ?? 'Unable to update KYC status.');
        }
    }

    redirect('employee/customers.php?customer_id=' . $postCustomerId);
}

$customers = search_customers_for_staff($query, $kycFilter);
$selectedCustomer = $viewId > 0 ? get_customer_profile_by_id($viewId) : null;
$selectedAccounts = $selectedCustomer !== null ? get_customer_accounts((int) $selectedCustomer['customer_id']) : [];

$pageTitle = 'Customers';
$layoutMode = 'app';
$activePage = 'customers';
$navBadges = get_employee_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<?php if ($selectedCustomer !== null): ?>
    <?php
    $kycBadge = match ($selectedCustomer['kyc_status']) {
        'verified' => 'badge-success',
        'rejected' => 'badge-error',
        default    => 'badge-warning',
    };
    ?>
    <div class="card" style="border-color: var(--accent-600);">
        <div class="card-header">
            <h2 class="card-title">Customer Profile #<?= e((string) $selectedCustomer['customer_id']) ?> &mdash; <?= e($selectedCustomer['full_name']) ?></h2>
            <a href="<?= e(url('employee/customers.php')) ?>" class="btn btn-secondary btn-sm">Close Profile</a>
        </div>
        <div class="card-body">
            <div class="grid-2">
                <div>
                    <div class="profile-header-box">
                        <?php if (!empty($selectedCustomer['profile_image'])): ?>
                            <img src="<?= e(url('avatar.php?customer_id=' . $selectedCustomer['customer_id'])) ?>"
                                 alt="<?= e($selectedCustomer['full_name']) ?>"
                                 class="profile-avatar-lg">
                        <?php else: ?>
                            <span class="profile-avatar-lg" aria-hidden="true">
                                <?= e(strtoupper(substr($selectedCustomer['full_name'], 0, 1))) ?>
                            </span>
                        <?php endif; ?>
                        <div>
                            <strong><?= e($selectedCustomer['full_name']) ?></strong>
                            <br><span class="text-muted"><?= e($selectedCustomer['email']) ?></span>
                            <br><span class="badge <?= e($kycBadge) ?>">KYC: <?= e(ucfirst($selectedCustomer['kyc_status'])) ?></span>
                        </div>
                    </div>

                    <p class="text-muted" style="font-size: 0.9rem;">
                        Phone: <?= e($selectedCustomer['phone']) ?><br>
                        Date of Birth: <span class="numeric"><?= e($selectedCustomer['dob']) ?></span><br>
                        Address: <?= e($selectedCustomer['address']) ?>
                    </p>

                    <form method="POST" action="<?= e(url('employee/customers.php')) ?>" style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
                        <?= csrf_field() ?>
                        <input type="hidden" name="customer_id" value="<?= e((string) $selectedCustomer['customer_id']) ?>">
                        <select name="kyc_status" class="form-control" style="max-width: 180px;">
                            <option value="pending" <?= $selectedCustomer['kyc_status'] === 'pending' ? 'selected' : '' ?>>Pending</option>
                            <option value="verified" <?= $selectedCustomer['kyc_status'] === 'verified' ? 'selected' : '' ?>>Verified</option>
                            <option value="rejected" <?= $selectedCustomer['kyc_status'] === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                        </select>
                        <button type="submit" class="btn btn-primary btn-sm">Update KYC Status</button>
                    </form>
                </div>

                <div>
                    <h3 style="font-size: 0.95rem; margin-bottom: 0.5rem;">Held Accounts (<?= e((string) count($selectedAccounts)) ?>)</h3>
                    <?php if (empty($selectedAccounts)): ?>
                        <p class="text-muted">No bank accounts held by this customer yet.</p>
                    <?php else: ?>
                        <div class="table-wrapper">
                            <table class="data-table">
                                <thead>
                                    <tr>
                                        <th>Account</th>
                                        <th>Type</th>
                                        <th>Balance</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($selectedAccounts as $acct): ?>
                                        <tr>
                                            <td class="numeric"><strong><?= e($acct['account_number']) ?></strong></td>
                                            <td><?= e(ucfirst($acct['account_type'])) ?> (<?= e(ucfirst($acct['ownership_type'])) ?>)</td>
                                            <td class="numeric"><?= e(format_currency($acct['balance'])) ?></td>
                                            <td><?= e(ucfirst($acct['status'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php endif; ?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">Registered Customers</h2>
        <span class="badge badge-info"><?= e((string) count($customers)) ?> Customers</span>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('employee/customers.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="custSearch">Search Name, Email, or Phone</label>
                <input type="text"
                       id="custSearch"
                       name="q"
                       class="form-control"
                       value="<?= e($query) ?>"
                       placeholder="Rahul, rahul@example.com, 9876...">
            </div>
            <div class="form-group">
                <label class="form-label" for="custKycFilter">KYC Status</label>
                <select id="custKycFilter" name="kyc" class="form-control">
                    <option value="">All KYC Statuses</option>
                    <option value="pending" <?= $kycFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="verified" <?= $kycFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
                    <option value="rejected" <?= $kycFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
            <div style="display: flex; gap: 0.5rem;">
                <button type="submit" class="btn btn-primary">Search</button>
                <a href="<?= e(url('employee/customers.php')) ?>" class="btn btn-secondary">Reset</a>
            </div>
        </form>

        <?php if (empty($customers)): ?>
            <div class="empty-state">
                <p>No customers found matching your search.</p>
            </div>
        <?php else: ?>
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Name &amp; Email</th>
                            <th>Phone</th>
                            <th>KYC Status</th>
                            <th>Active Accounts</th>
                            <th>Joined</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($customers as $c): ?>
                            <?php
                            $kycBadge = match ($c['kyc_status']) {
                                'verified' => 'badge-success',
                                'rejected' => 'badge-error',
                                default    => 'badge-warning',
                            };
                            ?>
                            <tr>
                                <td>
                                    <strong><?= e($c['full_name']) ?></strong>
                                    <br><small class="text-muted"><?= e($c['email']) ?></small>
                                </td>
                                <td class="numeric"><?= e($c['phone']) ?></td>
                                <td><span class="badge <?= e($kycBadge) ?>"><?= e(ucfirst($c['kyc_status'])) ?></span></td>
                                <td class="numeric"><?= e((string) $c['active_accounts_count']) ?></td>
                                <td><?= e(format_datetime($c['created_at'])) ?></td>
                                <td>
                                    <a href="<?= e(url('employee/customers.php?customer_id=' . $c['customer_id'])) ?>"
                                       class="btn btn-secondary btn-sm">Inspect / KYC</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
