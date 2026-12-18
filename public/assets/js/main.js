/**
 * BankSphere — Shared UI Interactions (Vanilla JavaScript)
 */

document.addEventListener('DOMContentLoaded', () => {
    // 1. Mobile sidebar drawer toggle
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const closeBtn = document.getElementById('sidebarCloseBtn');

    function setSidebarOpen(open) {
        if (!sidebar || !backdrop) return;
        sidebar.classList.toggle('is-open', open);
        backdrop.classList.toggle('is-visible', open);
    }

    if (toggleBtn) toggleBtn.addEventListener('click', () => setSidebarOpen(true));
    if (closeBtn) closeBtn.addEventListener('click', () => setSidebarOpen(false));
    if (backdrop) backdrop.addEventListener('click', () => setSidebarOpen(false));

    // 2. Dismissible flash alerts
    document.querySelectorAll('.alert-close').forEach((btn) => {
        btn.addEventListener('click', () => {
            const alert = btn.closest('.alert');
            if (alert) alert.remove();
        });
    });

    // 3. Reusable confirmation dialog for [data-confirm] links & forms
    const modalBackdrop = document.getElementById('confirmModalBackdrop');
    const modalMessage = document.getElementById('confirmModalMessage');
    const modalCancel = document.getElementById('confirmModalCancel');
    const modalClose = document.getElementById('confirmModalClose');
    const modalProceed = document.getElementById('confirmModalProceed');

    let pendingAction = null;

    function closeConfirmModal() {
        if (!modalBackdrop) return;
        modalBackdrop.hidden = true;
        pendingAction = null;
    }

    function openConfirmModal(message, onConfirm) {
        if (!modalBackdrop || !modalMessage) return;
        modalMessage.textContent = message;
        pendingAction = onConfirm;
        modalBackdrop.hidden = false;
    }

    if (modalCancel) modalCancel.addEventListener('click', closeConfirmModal);
    if (modalClose) modalClose.addEventListener('click', closeConfirmModal);

    if (modalProceed) {
        modalProceed.addEventListener('click', () => {
            const action = pendingAction;
            closeConfirmModal();
            if (typeof action === 'function') action();
        });
    }

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            setSidebarOpen(false);
            closeConfirmModal();
        }
    });

    // Attach confirmation to links/buttons with data-confirm
    document.querySelectorAll('a[data-confirm]').forEach((link) => {
        link.addEventListener('click', (event) => {
            event.preventDefault();
            const message = link.getAttribute('data-confirm') || 'Are you sure?';
            openConfirmModal(message, () => {
                window.location.href = link.href;
            });
        });
    });

    document.querySelectorAll('form[data-confirm]').forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (form.dataset.confirmed === '1') {
                return;
            }
            event.preventDefault();
            const message = form.getAttribute('data-confirm') || 'Are you sure?';
            openConfirmModal(message, () => {
                form.dataset.confirmed = '1';
                form.submit();
            });
        });
    });
});
