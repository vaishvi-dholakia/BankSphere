<?php
/**
 * BankSphere — Phase 3 Exit-Check Diagnostic Page
 *
 * Verifies:
 *  1. PHP 8.x & PDO_MySQL availability
 *  2. MySQL 8.0 connection via config/database.php
 *  3. Presence of all 16 schema tables
 *  4. Session & Flash message functionality
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';

start_secure_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['test_flash'])) {
    if (verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('success', 'Flash message & CSRF verification succeeded (PRG pattern working).');
    } else {
        set_flash('error', 'CSRF token validation failed.');
    }
    redirect('system_check.php');
}

$dbStatus = test_db_connection();
$phpOk = PHP_VERSION_ID >= 80000;
$pdoOk = extension_loaded('pdo_mysql');
$uploadsWritable = is_writable(UPLOAD_PATH);

$pageTitle = 'Phase 3 System Check';
$layoutMode = 'public';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container">
    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Phase 3 Exit Check &mdash; Environment &amp; PDO Verification</h2>
            <a href="<?= e(url('ui_preview.php')) ?>" class="btn btn-secondary btn-sm">Open UI Shell Preview</a>
        </div>
        <div class="card-body">
            <div class="table-wrapper">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Check</th>
                            <th>Status</th>
                            <th>Details</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>PHP Version (8.x required)</td>
                            <td>
                                <span class="badge <?= $phpOk ? 'badge-success' : 'badge-error' ?>">
                                    <?= $phpOk ? 'PASS' : 'FAIL' ?>
                                </span>
                            </td>
                            <td class="numeric">PHP <?= e(PHP_VERSION) ?></td>
                        </tr>
                        <tr>
                            <td>PDO MySQL Extension</td>
                            <td>
                                <span class="badge <?= $pdoOk ? 'badge-success' : 'badge-error' ?>">
                                    <?= $pdoOk ? 'PASS' : 'FAIL' ?>
                                </span>
                            </td>
                            <td><?= $pdoOk ? 'pdo_mysql loaded' : 'Missing pdo_mysql extension' ?></td>
                        </tr>
                        <tr>
                            <td>MySQL 8.0 PDO Connection</td>
                            <td>
                                <span class="badge <?= $dbStatus['ok'] ? 'badge-success' : 'badge-error' ?>">
                                    <?= $dbStatus['ok'] ? 'PASS' : 'FAIL' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($dbStatus['ok']): ?>
                                    Connected to MySQL <strong class="numeric"><?= e($dbStatus['version']) ?></strong>
                                <?php else: ?>
                                    <?= e($dbStatus['error']) ?> &mdash; Check <code>config/db_credentials.php</code>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <tr>
                            <td>Database Schema (16 Tables)</td>
                            <td>
                                <?php $schemaOk = $dbStatus['ok'] && $dbStatus['table_count'] === 16; ?>
                                <span class="badge <?= $schemaOk ? 'badge-success' : 'badge-warning' ?>">
                                    <?= $schemaOk ? 'PASS' : 'CHECK' ?>
                                </span>
                            </td>
                            <td class="numeric">
                                <?= e((string) $dbStatus['table_count']) ?> / 16 tables found in <code>banksphere</code>
                            </td>
                        </tr>
                        <tr>
                            <td>Uploads Directory Writable</td>
                            <td>
                                <span class="badge <?= $uploadsWritable ? 'badge-success' : 'badge-warning' ?>">
                                    <?= $uploadsWritable ? 'PASS' : 'WARN' ?>
                                </span>
                            </td>
                            <td><code><?= e(UPLOAD_PATH) ?></code></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div style="margin-top: 1.25rem; display: flex; flex-wrap: wrap; gap: 0.75rem; align-items: center;">
                <form method="POST" action="<?= e(url('system_check.php')) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="test_flash" value="1">
                    <button type="submit" class="btn btn-primary">Test CSRF + Flash Message (PRG)</button>
                </form>
                <span class="text-muted">Tests POST &rarr; Session Flash &rarr; Redirect &rarr; GET cycle.</span>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
