<?php
/**
 * BankSphere — Admin Employee Management Page
 */

declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../modules/admin_service.php';

$user = require_role('admin');
$pdo = get_db();

$formData = [
    'email'         => '',
    'full_name'     => '',
    'employee_code' => '',
    'phone'         => '',
    'department'    => 'Retail Operations',
    'designation'   => 'Banking Officer',
    'hired_at'      => date('Y-m-d'),
];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please try again.';
    } elseif (isset($_POST['toggle_user_id'], $_POST['new_status'])) {
        $res = update_user_status_by_admin(
            (int) $user['user_id'],
            (int) $_POST['toggle_user_id'],
            trim((string) $_POST['new_status'])
        );
        if ($res['ok']) {
            set_flash('success', 'Staff account status updated.');
        } else {
            set_flash('error', $res['error'] ?? 'Could not update status.');
        }
        redirect('admin/employees.php');
    } else {
        $formData = [
            'email'         => trim((string) ($_POST['email'] ?? '')),
            'full_name'     => trim((string) ($_POST['full_name'] ?? '')),
            'employee_code' => trim((string) ($_POST['employee_code'] ?? '')),
            'phone'         => trim((string) ($_POST['phone'] ?? '')),
            'department'    => trim((string) ($_POST['department'] ?? '')),
            'designation'   => trim((string) ($_POST['designation'] ?? '')),
            'hired_at'      => trim((string) ($_POST['hired_at'] ?? date('Y-m-d'))),
        ];
        $res = create_employee_account((int) $user['user_id'], array_merge($formData, [
            'password' => (string) ($_POST['password'] ?? ''),
        ]));
        if ($res['ok']) {
            set_flash('success', 'Employee ' . $formData['full_name'] . ' (' . strtoupper($formData['employee_code']) . ') created.');
            redirect('admin/employees.php');
        }
        $errors = $res['errors'];
    }
}

$employees = get_all_employees();

$pageTitle = 'Manage Employees';
$layoutMode = 'app';
$activePage = 'employees';
$navBadges = get_admin_nav_badges($pdo);

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="grid-2">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Add New Bank Employee</h2>
        </div>
        <div class="card-body">
            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-error" role="alert"><span><?= e($errors['general']) ?></span></div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('admin/employees.php')) ?>" data-validate-form novalidate>
                <?= csrf_field() ?>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="empName">Full Name</label>
                        <input type="text" id="empName" name="full_name" class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>" value="<?= e($formData['full_name']) ?>" required>
                        <?php if (isset($errors['full_name'])): ?><span class="form-error"><?= e($errors['full_name']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="empCode">Employee Code</label>
                        <input type="text" id="empCode" name="employee_code" class="form-control numeric <?= isset($errors['employee_code']) ? 'is-invalid' : '' ?>" value="<?= e($formData['employee_code']) ?>" placeholder="EMP002" required>
                        <?php if (isset($errors['employee_code'])): ?><span class="form-error"><?= e($errors['employee_code']) ?></span><?php endif; ?>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="empEmail">Email</label>
                        <input type="email" id="empEmail" name="email" class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>" value="<?= e($formData['email']) ?>" required>
                        <?php if (isset($errors['email'])): ?><span class="form-error"><?= e($errors['email']) ?></span><?php endif; ?>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="empPhone">Phone</label>
                        <input type="tel" id="empPhone" name="phone" class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>" value="<?= e($formData['phone']) ?>" required>
                        <?php if (isset($errors['phone'])): ?><span class="form-error"><?= e($errors['phone']) ?></span><?php endif; ?>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="empDept">Department</label>
                        <input type="text" id="empDept" name="department" class="form-control" value="<?= e($formData['department']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="empDesig">Designation</label>
                        <input type="text" id="empDesig" name="designation" class="form-control" value="<?= e($formData['designation']) ?>" required>
                    </div>
                </div>

                <div class="grid-2">
                    <div class="form-group">
                        <label class="form-label" for="empHired">Hire Date</label>
                        <input type="date" id="empHired" name="hired_at" class="form-control" value="<?= e($formData['hired_at']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="empPass">Initial Password</label>
                        <input type="password" id="empPass" name="password" class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>" minlength="8" required>
                        <?php if (isset($errors['password'])): ?><span class="form-error"><?= e($errors['password']) ?></span><?php endif; ?>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary">Create Employee</button>
            </form>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Staff Directory (<?= e((string) count($employees)) ?>)</h2>
        </div>
        <div class="card-body">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Name &amp; Role</th>
                            <th>Status</th>
                            <th>Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($employees as $emp): ?>
                            <tr>
                                <td class="numeric"><strong><?= e($emp['employee_code']) ?></strong></td>
                                <td>
                                    <strong><?= e($emp['full_name']) ?></strong>
                                    <br><small class="text-muted"><?= e($emp['email']) ?> &bull; <?= e(ucfirst($emp['role'])) ?></small>
                                </td>
                                <td>
                                    <span class="badge <?= $emp['user_status'] === 'active' ? 'badge-success' : 'badge-error' ?>">
                                        <?= e(ucfirst($emp['user_status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if ((int) $emp['user_id'] !== (int) $user['user_id']): ?>
                                        <form method="POST" action="<?= e(url('admin/employees.php')) ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="toggle_user_id" value="<?= e((string) $emp['user_id']) ?>">
                                            <input type="hidden" name="new_status" value="<?= $emp['user_status'] === 'active' ? 'inactive' : 'active' ?>">
                                            <button type="submit" class="btn btn-secondary btn-sm">
                                                <?= $emp['user_status'] === 'active' ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted">Current Admin</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
