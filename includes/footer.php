<?php
/**
 * BankSphere — Shared Page Footer & Confirmation Modal
 */

declare(strict_types=1);

$layoutMode = $layoutMode ?? 'app';
?>
<?php if ($layoutMode === 'app'): ?>
            </main>

            <footer class="app-footer">
                <span>&copy; <?= e(date('Y')) ?> <?= e(APP_NAME) ?> &mdash; Educational Digital Banking Simulation</span>
                <span>All balances and transactions are simulated demo data.</span>
            </footer>
        </div>
    </div>
<?php else: ?>
    </main>

    <footer class="public-footer">
        <div class="container public-footer-inner">
            <span>&copy; <?= e(date('Y')) ?> <?= e(APP_NAME) ?> &mdash; <?= e(APP_TAGLINE) ?></span>
            <span>Educational Simulation Only &bull; No Real Financial Services</span>
        </div>
    </footer>
<?php endif; ?>

<!-- Reusable Confirmation Modal (triggered by [data-confirm] elements) -->
<div class="modal-backdrop" id="confirmModalBackdrop" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-labelledby="confirmModalTitle">
        <div class="modal-header">
            <h2 id="confirmModalTitle">Confirm Action</h2>
            <button type="button" class="modal-close" id="confirmModalClose" aria-label="Close dialog">&times;</button>
        </div>
        <div class="modal-body">
            <p id="confirmModalMessage">Are you sure you want to continue?</p>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-secondary" id="confirmModalCancel">Cancel</button>
            <button type="button" class="btn btn-primary" id="confirmModalProceed">Confirm</button>
        </div>
    </div>
</div>

<script src="<?= e(url('assets/js/main.js')) ?>"></script>
<script src="<?= e(url('assets/js/validation.js')) ?>"></script>
</body>
</html>
