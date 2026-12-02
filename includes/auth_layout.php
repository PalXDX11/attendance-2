<?php
/*
 * Shared layout of the pages you see before signing in (login, register, forgot, reset, verify).
 * Use authPageStart(...) before the content and authPageEnd() after it.
 * These pages live in the app root, so asset paths are relative to it.
 */

function authPageStart($title, $eyebrow, $heading, $sub = '', $includeBiometrics = false) {
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="assets/images/oppa%27s%20logo.jpg">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= htmlspecialchars($title) ?> | Oppa's Samgyeopsal</title>
    <link rel="stylesheet" href="assets/style.css?v=20261112-copyright-footer">
    <link rel="stylesheet" href="assets/auth.css?v=20261112-copyright-footer">
    <?php if ($includeBiometrics): ?>
    <script defer src="https://cdn.jsdelivr.net/npm/face-api.js@0.22.2/dist/face-api.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/tesseract.js@5.1.1/dist/tesseract.min.js"></script>
    <?php endif; ?>
    <script src="assets/camera-capture.js?v=20261117-centered-face-capture" defer></script>
</head>
<body class="login-split<?= $title === 'Register' ? ' registration-page' : '' ?>">

    <div class="ls-left">
        <div class="ls-hero">
            <span class="ls-status">Biometric attendance system</span>
            <h2>Welcome to Oppa&rsquo;s Samgyeopsal</h2>
            <p>A secure biometric attendance workspace built for the people who keep Oppa&rsquo;s Samgyeopsal moving.</p>
            <ul>
                <li><img src="assets/images/icons/fingerprint.svg" alt="">Biometric verified</li>
                <li><img src="assets/images/icons/timer.svg" alt="">Real-time salary</li>
                <li><img src="assets/images/icons/shield-check.svg" alt="">Transparent deductions</li>
            </ul>
        </div>

        <div class="ls-brand">
            <img class="brand-mark logo-image" src="assets/images/oppa%27s%20logo.jpg" alt="Oppa's Samgyeopsal logo">
            <div>
                <strong>Oppa's Samgyeopsal</strong>
                <span>Attendance &amp; Payroll</span>
            </div>
        </div>
    </div>

    <div class="ls-right">
        <div class="ls-form">
            <div class="mobile-brand"><img class="brand-mark logo-image" src="assets/images/oppa%27s%20logo.jpg" alt=""><strong>Oppa's Samgyeopsal</strong></div>

            <div class="ls-heading">
                <span class="eyebrow"><?= htmlspecialchars($eyebrow) ?></span>
                <h1><?= htmlspecialchars($heading) ?></h1>
                <?php if ($sub !== ''): ?><p class="sub"><?= htmlspecialchars($sub) ?></p><?php endif; ?>
            </div>
<?php
}

function authPageEnd() {
    ?>
        </div>

        <footer class="ls-foot">
            <span>Biometric Attendance and Real-Time Salary Calculation System</span>
            <span>&copy; <?= date('Y') ?> Oppa&rsquo;s Samgyeopsal. All rights reserved.</span>
        </footer>
    </div>

</body>
</html>
<?php
}

// One labelled input with an icon, in the login style
function authField($id, $label, $type, $icon, $placeholder, $value = '', $extra = '') {
    ?>
                <div>
                    <label for="<?= $id ?>"><?= htmlspecialchars($label) ?></label>
                    <div class="ls-input">
                        <img src="assets/images/icons/<?= $icon ?>.svg" alt="">
                        <input type="<?= $type ?>" id="<?= $id ?>" name="<?= $id ?>" placeholder="<?= htmlspecialchars($placeholder) ?>" value="<?= htmlspecialchars($value) ?>" <?= $extra ?>>
                    </div>
                </div>
<?php
}
