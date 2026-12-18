<?php
/**
 * BankSphere — Customer Self-Registration Page (2-Step Minimalist Onboarding)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';

require_guest();

$formData = [
    'full_name' => '',
    'email'     => '',
    'phone'     => '',
    'dob'       => '',
    'address'   => '',
];
$errors = [];
$initialStep = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $formData = [
        'full_name' => trim((string) ($_POST['full_name'] ?? '')),
        'email'     => trim((string) ($_POST['email'] ?? '')),
        'phone'     => trim((string) ($_POST['phone'] ?? '')),
        'dob'       => trim((string) ($_POST['dob'] ?? '')),
        'address'   => trim((string) ($_POST['address'] ?? '')),
    ];

    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errors['general'] = 'Your security token expired. Please submit the form again.';
    } else {
        $result = register_customer([
            'full_name'        => $formData['full_name'],
            'email'            => $formData['email'],
            'phone'            => $formData['phone'],
            'dob'              => $formData['dob'],
            'address'          => $formData['address'],
            'password'         => (string) ($_POST['password'] ?? ''),
            'confirm_password' => (string) ($_POST['confirm_password'] ?? ''),
        ]);

        if ($result['ok']) {
            set_flash('success', 'Customer account created successfully! Please sign in to continue.');
            redirect('login.php');
        }

        $errors = $result['errors'];
        if (
            !isset($errors['full_name'])
            && !isset($errors['email'])
            && !isset($errors['phone'])
            && !isset($errors['dob'])
        ) {
            $initialStep = 2;
        }
    }
}

$pageTitle = 'Customer Registration';
$layoutMode = 'public';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container">
    <div class="card" style="max-width: 540px; margin: 2rem auto; box-shadow: var(--shadow-md);">
        <section class="auth-panel">
            <div class="auth-panel-header" style="text-align: center;">
                <div style="display: inline-flex; align-items: center; gap: 0.55rem; margin-bottom: 0.85rem;">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle cx="12" cy="12" r="9.5" stroke="#0F2942" stroke-width="1.6"/>
                        <ellipse cx="12" cy="12" rx="4.2" ry="9.5" stroke="#0F2942" stroke-width="1.4"/>
                        <path d="M2.5 12h19" stroke="#0F2942" stroke-width="1.4"/>
                        <path d="M16.5 11.5L21 13.2v3.3c0 2.5-1.9 4.5-4.5 5.2-2.6-.7-4.5-2.7-4.5-5.2v-3.3l4.5-1.7z" fill="#1E5B94" stroke="#FFFFFF" stroke-width="1.1"/>
                    </svg>
                    <strong style="font-size: 1.2rem; color: var(--navy-800); letter-spacing: -0.02em;"><?= e(APP_NAME) ?></strong>
                </div>
                <h2>Create Customer Account</h2>
                <p class="text-muted" style="margin-bottom: 0;">Open your secure personal banking account in minutes.</p>
            </div>

            <div class="stepper-header" aria-label="Registration Progress">
                <div class="stepper-item <?= $initialStep === 1 ? 'is-active' : '' ?>" id="stepIndicator1">
                    <span class="stepper-badge">1</span>
                    <span>Personal Details</span>
                </div>
                <div class="stepper-item <?= $initialStep === 2 ? 'is-active' : '' ?>" id="stepIndicator2">
                    <span class="stepper-badge">2</span>
                    <span>Security &amp; Address</span>
                </div>
            </div>
            <div class="stepper-track">
                <div class="stepper-fill" id="stepperFill" style="width: <?= $initialStep === 2 ? '100%' : '50%' ?>;"></div>
            </div>

            <?php if (!empty($errors['general'])): ?>
                <div class="alert alert-error" role="alert">
                    <span><?= e($errors['general']) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('register.php')) ?>" id="registerForm" data-validate-form novalidate>
                <?= csrf_field() ?>

                <div id="regStep1" <?= $initialStep === 2 ? 'hidden' : '' ?>>
                    <div class="form-group">
                        <label class="form-label" for="regFullName">Full Name</label>
                        <input type="text"
                               id="regFullName"
                               name="full_name"
                               class="form-control <?= isset($errors['full_name']) ? 'is-invalid' : '' ?>"
                               value="<?= e($formData['full_name']) ?>"
                               placeholder="e.g. Aarav Patel"
                               maxlength="120"
                               required>
                        <?php if (isset($errors['full_name'])): ?>
                            <span class="form-error"><?= e($errors['full_name']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label class="form-label" for="regEmail">Email Address</label>
                            <input type="email"
                                   id="regEmail"
                                   name="email"
                                   class="form-control <?= isset($errors['email']) ? 'is-invalid' : '' ?>"
                                   value="<?= e($formData['email']) ?>"
                                   placeholder="aarav@example.com"
                                   maxlength="150"
                                   autocomplete="email"
                                   required>
                            <?php if (isset($errors['email'])): ?>
                                <span class="form-error"><?= e($errors['email']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="regPhone">Phone Number</label>
                            <input type="tel"
                                   id="regPhone"
                                   name="phone"
                                   class="form-control <?= isset($errors['phone']) ? 'is-invalid' : '' ?>"
                                   value="<?= e($formData['phone']) ?>"
                                   placeholder="9876543210"
                                   maxlength="20"
                                   required>
                            <?php if (isset($errors['phone'])): ?>
                                <span class="form-error"><?= e($errors['phone']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="regDob">Date of Birth</label>
                        <input type="date"
                               id="regDob"
                               name="dob"
                               class="form-control <?= isset($errors['dob']) ? 'is-invalid' : '' ?>"
                               value="<?= e($formData['dob']) ?>"
                               max="<?= e(date('Y-m-d', strtotime('-18 years'))) ?>"
                               required>
                        <?php if (isset($errors['dob'])): ?>
                            <span class="form-error"><?= e($errors['dob']) ?></span>
                        <?php else: ?>
                            <small class="form-hint">Applicants must be at least 18 years old.</small>
                        <?php endif; ?>
                    </div>

                    <button type="button" class="btn btn-primary btn-block" id="btnNextStep">Continue</button>
                </div>

                <div id="regStep2" <?= $initialStep === 1 ? 'hidden' : '' ?>>
                    <div class="form-group">
                        <label class="form-label" for="regAddress">Residential Address</label>
                        <input type="text"
                               id="regAddress"
                               name="address"
                               class="form-control <?= isset($errors['address']) ? 'is-invalid' : '' ?>"
                               value="<?= e($formData['address']) ?>"
                               placeholder="House No, Street, City, State, PIN"
                               maxlength="255"
                               required>
                        <?php if (isset($errors['address'])): ?>
                            <span class="form-error"><?= e($errors['address']) ?></span>
                        <?php endif; ?>
                    </div>

                    <div class="grid-2">
                        <div class="form-group">
                            <label class="form-label" for="regPassword">Password</label>
                            <input type="password"
                                   id="regPassword"
                                   name="password"
                                   class="form-control <?= isset($errors['password']) ? 'is-invalid' : '' ?>"
                                   minlength="8"
                                   autocomplete="new-password"
                                   data-password-source
                                   required>
                            <?php if (isset($errors['password'])): ?>
                                <span class="form-error"><?= e($errors['password']) ?></span>
                            <?php else: ?>
                                <small class="form-hint">Min 8 chars, upper, lower &amp; number.</small>
                            <?php endif; ?>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="regConfirmPassword">Confirm Password</label>
                            <input type="password"
                                   id="regConfirmPassword"
                                   name="confirm_password"
                                   class="form-control <?= isset($errors['confirm_password']) ? 'is-invalid' : '' ?>"
                                   minlength="8"
                                   autocomplete="new-password"
                                   data-password-confirm
                                   required>
                            <?php if (isset($errors['confirm_password'])): ?>
                                <span class="form-error"><?= e($errors['confirm_password']) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div style="display: flex; gap: 0.75rem;">
                        <button type="button" class="btn btn-secondary" id="btnPrevStep" style="flex: 0 0 auto;">Back</button>
                        <button type="submit" class="btn btn-primary" style="flex: 1;">Create Account</button>
                    </div>
                </div>
            </form>

            <div class="auth-panel-footer" style="text-align: center;">
                Already have an account? <a href="<?= e(url('login.php')) ?>">Sign In</a>
            </div>
        </section>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const step1 = document.getElementById('regStep1');
    const step2 = document.getElementById('regStep2');
    const ind1 = document.getElementById('stepIndicator1');
    const ind2 = document.getElementById('stepIndicator2');
    const fill = document.getElementById('stepperFill');
    const btnNext = document.getElementById('btnNextStep');
    const btnPrev = document.getElementById('btnPrevStep');

    if (!step1 || !step2 || !btnNext || !btnPrev) return;

    const step1Inputs = [
        document.getElementById('regFullName'),
        document.getElementById('regEmail'),
        document.getElementById('regPhone'),
        document.getElementById('regDob'),
    ];

    function goToStep(step) {
        const isStep2 = step === 2;
        step1.hidden = isStep2;
        step2.hidden = !isStep2;
        if (ind1) ind1.classList.toggle('is-active', !isStep2);
        if (ind2) ind2.classList.toggle('is-active', isStep2);
        if (fill) fill.style.width = isStep2 ? '100%' : '50%';
    }

    btnNext.addEventListener('click', () => {
        for (const input of step1Inputs) {
            if (input && !input.checkValidity()) {
                input.reportValidity();
                return;
            }
        }
        goToStep(2);
    });

    btnPrev.addEventListener('click', () => goToStep(1));
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
