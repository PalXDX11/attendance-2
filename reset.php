<?php
require_once __DIR__ . '/includes/auth_bootstrap.php';
require_once 'includes/mailer.php';
require_once 'includes/auth_layout.php';
date_default_timezone_set('Asia/Manila');

$token = $_GET['token'] ?? ($_POST['token'] ?? '');
$token = is_string($token) ? $token : '';
$error = '';

// Find a valid, unused, unexpired reset link
$reset = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare("SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL");
    $stmt->execute([tokenHash($token)]);
    $row = $stmt->fetch();
    if ($row && strtotime($row['expires_at']) > time()) $reset = $row;
}

if ($reset && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    if (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } else {
        $userStmt = $pdo->prepare("SELECT username, email FROM users WHERE id = ?");
        $userStmt->execute([$reset['user_id']]);
        $user = $userStmt->fetch();

        $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
        $pdo->prepare("UPDATE password_resets SET used_at = ? WHERE id = ?")->execute([date('Y-m-d H:i:s'), $reset['id']]);
        $pdo->prepare("DELETE FROM password_resets WHERE user_id = ? AND used_at IS NULL")->execute([$reset['user_id']]);
        $pdo->prepare("DELETE FROM auth_attempts WHERE kind IN ('login','login_ip')")->execute();   // let the person try the new password
        logAction($pdo, $reset['user_id'], 'reset_password', 'Password changed using the email reset link');

        $notificationFailed = false;
        if ($user) {
            $changedAt = date('Y-m-d H:i:s');
            [$employeeHtml, $employeeText] = mailTemplate('Your password was changed', [
                "The password for your account ({$user['username']}) was changed on {$changedAt}.",
                'If you did not make this change, contact your administrator immediately.',
            ]);
            if (!sendMail($user['email'], 'Your password was changed', $employeeHtml, $employeeText)) {
                error_log('Password reset notification could not be sent to the account owner.');
                $notificationFailed = true;
            }

            $admins = $pdo->query("SELECT email FROM users WHERE role = 'admin' AND is_active = 1")->fetchAll(PDO::FETCH_COLUMN);
            $adminEmails = array_unique(array_filter($admins, static function ($email) use ($user) {
                return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL)
                    && strtolower($email) !== strtolower($user['email']);
            }));
            [$adminHtml, $adminText] = mailTemplate('Employee password changed', [
                "The password for employee account {$user['username']} ({$user['email']}) was changed using the email reset link on {$changedAt}.",
                'If the employee did not make this change, contact them and follow your account security procedures.',
            ]);
            foreach ($adminEmails as $adminEmail) {
                if (!sendMail($adminEmail, 'Employee password changed', $adminHtml, $adminText)) {
                    error_log('Password reset notification could not be sent to an administrator.');
                    $notificationFailed = true;
                }
            }
        } else {
            error_log('Password reset succeeded, but the account record was unavailable for notifications.');
            $notificationFailed = true;
        }

        setFlash(
            'auth',
            'success',
            $notificationFailed
                ? 'Your password was changed, but one or more notification emails could not be sent.'
                : 'Your password was changed. You can sign in now.'
        );
        header('Location: login.php');
        exit;
    }
}

if (!$reset) {
    authPageStart('Link not valid', 'Reset link', 'This link is not valid', '');
    ?>
            <div class="msg error">The reset link is wrong, already used, or older than 1 hour.</div>
            <a class="ls-cta" href="forgot.php">Get a new link</a>
    <?php
    authPageEnd();
    exit;
}

authPageStart('Choose a new password', 'Reset password', 'Choose a new password', 'Pick a password you have not used before.');
?>
            <form method="POST" class="ls-fields">
                <?= csrfField() ?>
                <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">
                <?php if ($error) echo "<div class='msg error'>" . htmlspecialchars($error) . "</div>"; ?>
                <?php authField('password', 'New password', 'password', 'lock-keyhole', 'At least 8 characters', '', 'required minlength="8" autofocus autocomplete="new-password"'); ?>
                <?php authField('confirm', 'Confirm new password', 'password', 'lock-keyhole', 'Type it again', '', 'required minlength="8" autocomplete="new-password"'); ?>
                <button type="submit" class="btn-block">Change password <img src="assets/images/icons/arrow-right.svg" alt=""></button>
            </form>
<?php authPageEnd();
