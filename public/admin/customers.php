<?php
/**
 * BankSphere — Admin Customer Oversight Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';
require_once __DIR__ . '/../../modules/customer_service.php';

$user = require_role('admin');
$pdo = get_db();

$query     = trim((string) ($_GET['q'] ?? ''));
$kycFilter = trim((string) ($_GET['kyc'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_user_id'], $_POST['new_status'])) {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('error', 'Invalid security token.');
    } else {
        $res = update_user_status_by_admin((int) $user['user_id'], (int) $_POST['toggle_user_id'], trim((string) $_POST['new_status']));
        if ($res['ok']) {
            set_flash('success', 'Customer user status updated.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not update customer status.');
        }
    }
    redirect('admin/customers.php');
}

$customers = search_customers_for_staff($query, $kycFilter);

$pageTitle = 'Customers Oversight';
$layoutMode = 'app';
$activePage = 'customers';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="card">
    <div class="card-header">
        <h2 class="card-title">All Registered Customers (<?= e((string) count($customers)) ?>)</h2>
    </div>
    <div class="card-body">
        <form method="GET" action="<?= e(url('admin/customers.php')) ?>" class="filter-bar">
            <div class="form-group">
                <label class="form-label" for="admCustQ">Search</label>
                <input type="text" id="admCustQ" name="q" class="form-control" value="<?= e($query) ?>" placeholder="Name, email, or phone">
            </div>
            <div class="form-group">
                <label class="form-label" for="admCustKyc">KYC Status</label>
                <select id="admCustKyc" name="kyc" class="form-control">
                    <option value="">All</option>
                    <option value="pending" <?= $kycFilter === 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="verified" <?= $kycFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
                    <option value="rejected" <?= $kycFilter === 'rejected' ? 'selected' : '' ?>>Rejected</option>
                </select>
            </div>
            <button type="submit" class="btn btn-primary">Filter</button>
        </form>

        <div class="table-wrapper">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Customer</th>
                        <th>KYC</th>
                        <th>Accounts</th>
                        <th>Login Status</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($customers as $c): ?>
                        <tr>
                            <td>
                                <strong><?= e($c['full_name']) ?></strong>
                                <br><small class="text-muted"><?= e($c['email']) ?> &bull; <?= e($c['phone']) ?></small>
                            </td>
                            <td><span class="badge badge-info"><?= e(ucfirst($c['kyc_status'])) ?></span></td>
                            <td class="numeric"><?= e((string) $c['active_accounts_count']) ?></td>
                            <td>
                                <span class="badge <?= $c['user_status'] === 'active' ? 'badge-success' : 'badge-error' ?>">
                                    <?= e(ucfirst($c['user_status'])) ?>
                                </span>
                            </td>
                            <td>
                                <form method="POST" action="<?= e(url('admin/customers.php')) ?>">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="toggle_user_id" value="<?= e((string) $c['user_id']) ?>">
                                    <input type="hidden" name="new_status" value="<?= $c['user_status'] === 'active' ? 'suspended' : 'active' ?>">
                                    <button type="submit" class="btn btn-secondary btn-sm">
                                        <?= $c['user_status'] === 'active' ? 'Suspend' : 'Activate' ?>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
