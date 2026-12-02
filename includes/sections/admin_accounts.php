<?php
$flash = getFlash('admins');
$admins = $pdo->query("
    SELECT id, username, email, is_active
    FROM users
    WHERE role = 'admin'
    ORDER BY id
")->fetchAll();
foreach ($admins as &$admin) {
    $admin['face_enrolled'] = readUserFaceTemplate((int)$admin['id']) !== null;
}
unset($admin);
?>

<section id="admins" class="page-section">
    <div class="page-head">
        <span class="eyebrow">Access control</span>
        <h1>Admin accounts</h1>
        <p>Create a separate administrator login for each trusted person. The new administrator must complete a live face enrollment before the account is created.</p>
    </div>

    <?php if ($flash): ?>
        <div class="msg <?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['msg']) ?></div>
    <?php endif; ?>

    <div class="split-rates">
        <div class="panel">
            <div class="panel-head">
                <div>
                    <h3>Current administrators</h3>
                    <span class="small"><?= count($admins) ?> admin account<?= count($admins) === 1 ? '' : 's' ?></span>
                </div>
            </div>
            <div class="table-wrap">
                <table>
                    <tr><th>Username</th><th>Email</th><th>Status</th><th>Face</th></tr>
                    <?php foreach ($admins as $admin): ?>
                    <tr>
                        <td><?= htmlspecialchars($admin['username']) ?></td>
                        <td><?= htmlspecialchars($admin['email']) ?></td>
                        <td><span class="badge <?= (int)$admin['is_active'] === 1 ? 'active' : 'inactive' ?>"><?= (int)$admin['is_active'] === 1 ? 'Active' : 'Inactive' ?></span></td>
                        <td><?= $admin['face_enrolled'] ? 'Enrolled' : 'Not enrolled' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </table>
            </div>
        </div>

        <div class="panel">
            <div class="panel-head">
                <div>
                    <h3>Add administrator</h3>
                    <span class="small">Have the new administrator complete face enrollment before creating the account.</span>
                </div>
            </div>
            <form method="POST" class="panel-body form-stack" data-camera-form>
                <?= csrfField() ?>
                <input type="hidden" name="action" value="add_admin">
                <div class="field">
                    <label for="admin_username">Username</label>
                    <input type="text" id="admin_username" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="off" required>
                </div>
                <div class="field">
                    <label for="admin_email">Email</label>
                    <input type="email" id="admin_email" name="email" maxlength="190" autocomplete="email" required>
                </div>
                <div class="field">
                    <label for="admin_password">Temporary password</label>
                    <input type="password" id="admin_password" name="password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="field">
                    <label for="admin_confirm_password">Confirm temporary password</label>
                    <input type="password" id="admin_confirm_password" name="confirm_password" minlength="8" autocomplete="new-password" required>
                </div>
                <div class="field">
                    <label for="current_admin_password">Your current admin password</label>
                    <input type="password" id="current_admin_password" name="current_password" autocomplete="current-password" required>
                </div>
                <div class="verification-capture">
                    <label>New administrator face enrollment</label>
                    <p class="ls-hint">The new administrator must be present. Start verification, center their face, have them look slightly left, slightly right, then back at the center. The photo is captured only after they return to center. This basic browser check is not spoof-proof.</p>
                    <video class="camera-video" data-camera-video playsinline autoplay muted hidden></video>
                    <img class="capture-preview" data-preview="face_image" alt="Face enrollment preview" hidden>
                    <input type="hidden" name="face_image" data-image-value="face_image" data-required-image>
                    <input type="hidden" name="face_descriptor" data-face-descriptor>
                    <div class="capture-actions">
                        <button type="button" class="sm" data-camera-start>Start verify</button>
                        <button type="button" class="sm gray" data-face-retake hidden>Retake</button>
                    </div>
                    <p class="capture-status" data-capture-status aria-live="polite"></p>
                    <p class="capture-status" data-face-status aria-live="polite"></p>
                </div>
                <button type="submit" class="btn-block">Create Admin Account</button>
            </form>
        </div>
    </div>

</section>
