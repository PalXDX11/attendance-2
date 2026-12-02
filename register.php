<?php
require_once __DIR__ . '/includes/auth_bootstrap.php';
require_once 'includes/verification.php';
require_once 'includes/mailer.php';
require_once 'includes/auth_layout.php';
date_default_timezone_set('Asia/Manila');

$error = '';
$done  = false;
$v = ['full_name' => '', 'email' => '', 'username' => '', 'id_type' => ''];
$idProfile = ['first_name' => '', 'middle_name' => '', 'last_name' => '', 'id_number' => '', 'address' => ''];
$idTypes = philippineIdTypes();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $v['full_name'] = trim($_POST['full_name'] ?? '');
    $v['email']     = strtolower(trim($_POST['email'] ?? ''));
    $v['username']  = trim($_POST['username'] ?? '');
    $v['id_type']   = is_string($_POST['id_type'] ?? null) ? $_POST['id_type'] : '';
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';
    $idFrontImage = $_POST['id_front_image'] ?? '';
    $idBackImage = $_POST['id_back_image'] ?? '';
    $idTypeScan = $_POST['id_type_scan'] ?? '';
    $idProfile = normalizeRegistrationIdProfile($_POST['id_profile'] ?? []);
    $faceImage = $_POST['face_image'] ?? '';
    $faceDescriptor = $_POST['face_descriptor'] ?? '';
    $ip = clientIp();

    cleanupExpiredRegistrations($pdo);

    $taken = function ($column, $value) use ($pdo) {
        $stmt = $pdo->prepare("SELECT (SELECT COUNT(*) FROM users WHERE $column = ?) + (SELECT COUNT(*) FROM registrations WHERE $column = ? AND status IN ('unverified','pending'))");
        $stmt->execute([$value, $value]);
        return (int)$stmt->fetchColumn() > 0;
    };

    if (tooManyAttempts($pdo, 'register', $ip, 5, 60)) {
        $error = 'Too many sign-up attempts. Please try again later.';
    } elseif (strlen($v['full_name']) < 2 || strlen($v['full_name']) > 100) {
        $error = 'Please enter your full name.';
    } elseif (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || strlen($v['email']) > 190
        || !preg_match('/@gmail\.com$/i', $v['email'])) {
        $error = 'Please use a valid Gmail address ending in @gmail.com.';
    } elseif (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $v['username'])) {
        $error = 'Username must be 3-50 characters (letters, numbers, . _ -).';
    } elseif (!in_array($v['id_type'], $idTypes, true)) {
        $error = 'Please select the type of Philippine ID you are submitting.';
    } elseif (($_POST['face_consent'] ?? '') !== '1') {
        $error = 'Please confirm that you agree to face matching for sign-in.';
    } elseif (!is_string($idFrontImage) || $idFrontImage === '' || !is_string($idBackImage) || $idBackImage === ''
        || !is_string($faceImage) || $faceImage === '') {
        $error = 'Please add clear photos of both sides of your ID and a face photo.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'The two passwords do not match.';
    } elseif ($taken('email', $v['email'])) {
        $error = 'This email is already registered. Try signing in, or use "Forgot password".';
    } elseif ($taken('username', $v['username'])) {
        $error = 'That username is already taken.';
    } else {
        recordAttempt($pdo, 'register', $ip);
        $token = newToken();
        $pdo->prepare("INSERT INTO registrations (full_name, email, username, password_hash, token_hash, status, created_at) VALUES (?, ?, ?, ?, ?, 'unverified', ?)")
            ->execute([$v['full_name'], $v['email'], $v['username'], password_hash($password, PASSWORD_DEFAULT), $token['hash'], date('Y-m-d H:i:s')]);
        $regId = (int)$pdo->lastInsertId();

        try {
            saveRegistrationVerification($regId, $v['id_type'], $idFrontImage, $idBackImage, $faceImage, $faceDescriptor, $idTypeScan, $idProfile);
            $link = appBaseUrl() . '/verify.php?token=' . $token['raw'];
            [$html, $text] = mailTemplate('Confirm your email', [
                "Hi {$v['full_name']}, thanks for registering at Oppa's Samgyeopsal.",
                'Please confirm your email address. The link works for 24 hours.',
                'After that, the admin will review both sides of your ID and your face enrollment before approval.',
                "If you did not register, you can ignore this email.",
            ], 'Confirm my email', $link);

            if (sendMail($v['email'], 'Confirm your email', $html, $text)) {
                $done = true;
            } else {
                deleteRegistrationVerification($regId);
                $pdo->prepare("DELETE FROM registrations WHERE id = ?")->execute([$regId]);
                $error = 'We could not send the confirmation email. Please check the email address and try again, or tell your manager.';
            }
        } catch (InvalidArgumentException $e) {
            $pdo->prepare("DELETE FROM registrations WHERE id = ?")->execute([$regId]);
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Registration verification storage failed: ' . $e->getMessage());
            deleteRegistrationVerification($regId);
            $pdo->prepare("DELETE FROM registrations WHERE id = ?")->execute([$regId]);
            $error = 'We could not save your verification images securely. Please try again or tell your manager.';
        }
    }
}

if ($done) {
    authPageStart('Check your email', 'Almost there', 'Check your email', '');
    ?>
            <div class="msg success">We sent a confirmation link to <strong><?= htmlspecialchars($v['email']) ?></strong>.</div>
            <p class="sub">1. Open the email and click <b>Confirm my email</b> (valid for 24 hours).<br>
               2. The admin reviews your registration.<br>
               3. When it is approved you will get another email, and you can sign in.</p>
            <a class="ls-cta" href="login.php">Back to sign in</a>
    <?php
    authPageEnd();
    exit;
}

authPageStart('Register', 'New employee', 'Join the team', 'Create your account in three clear steps.', true);
?>
            <form method="POST" class="ls-fields" data-camera-form>
                <?= csrfField() ?>
                <?php if ($error) echo "<div class='msg error'>" . htmlspecialchars($error) . "</div>"; ?>

                <div class="registration-progress" aria-label="Registration progress">
                    <span data-registration-progress="0" aria-current="step"><span class="registration-step-number">1</span><span>Account</span></span>
                    <span data-registration-progress="1"><span class="registration-step-number">2</span><span>ID details</span></span>
                    <span data-registration-progress="2"><span class="registration-step-number">3</span><span>Face &amp; review</span></span>
                </div>

                <section class="registration-step" data-registration-step="0" aria-labelledby="registration-step-0">
                    <div class="registration-step-heading">
                        <span>Step 1 of 3</span>
                        <h2 id="registration-step-0" tabindex="-1">Create your account</h2>
                        <p>Enter your account and contact details.</p>
                    </div>
                <?php authField('full_name', 'Full name', 'text', 'user-round', 'As it appears on your work record', $v['full_name'], 'required maxlength="100" autofocus autocomplete="name" data-id-name'); ?>
                <?php authField('email', 'Gmail address', 'email', 'mail', 'you@gmail.com', $v['email'], 'required maxlength="190" autocomplete="email"'); ?>
                <p class="ls-hint">Use an active Gmail inbox that you can open to confirm your registration.</p>
                <?php authField('username', 'Username', 'text', 'user-round', 'Choose a username', $v['username'], 'required maxlength="50" pattern="[A-Za-z0-9._\\-]{3,50}" autocomplete="username"'); ?>
                <div>
                    <?php authField('password', 'Password', 'password', 'lock-keyhole', 'At least 8 characters', '', 'required minlength="8" autocomplete="new-password"'); ?>
                </div>
                <?php authField('confirm', 'Confirm password', 'password', 'lock-keyhole', 'Type the password again', '', 'required minlength="8" autocomplete="new-password"'); ?>
                    <button type="button" class="btn-block registration-next" data-registration-next>Next</button>
                </section>

                <section class="registration-step" data-registration-step="1" aria-labelledby="registration-step-1" hidden>
                    <div class="registration-step-heading">
                        <span>Step 2 of 3</span>
                        <h2 id="registration-step-1" tabindex="-1">Scan your ID</h2>
                        <p>Choose your ID type, capture both sides, then check the details OCR suggests.</p>
                    </div>
                <div>
                    <label for="id_type">Philippine ID type</label>
                    <select id="id_type" name="id_type" data-id-type-select required>
                        <option value="">Select your ID</option>
                        <?php foreach ($idTypes as $idType): ?>
                            <option value="<?= htmlspecialchars($idType) ?>" <?= $v['id_type'] === $idType ? 'selected' : '' ?>><?= htmlspecialchars($idType) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="verification-capture">
                    <label for="id_front_file">ID front</label>
                    <p class="ls-hint">Photograph the front of your ID. The browser will read visible text and compare it with your selected ID type; check the scan and your name before continuing.</p>
                    <video class="camera-video" data-id-camera-video="front" playsinline autoplay muted hidden></video>
                    <div class="capture-actions">
                        <button type="button" class="sm" data-id-camera-start="front">Open camera for front</button>
                        <button type="button" class="sm" data-id-camera-take="front" hidden>Capture front</button>
                        <button type="button" class="sm gray" data-id-image-retake="front" hidden>Retake front</button>
                        <button type="button" class="sm gray" data-id-image-remove="front" hidden>Remove photo</button>
                    </div>
                    <p class="capture-status" data-id-camera-status="front" aria-live="polite"></p>
                    <label class="capture-fallback" for="id_front_file">Or upload a clear photo</label>
                    <input id="id_front_file" type="file" accept="image/jpeg,image/png" capture="environment" data-image-input="id_front_image">
                    <input type="hidden" name="id_front_image" data-image-value="id_front_image" data-required-image>
                    <img class="capture-preview" data-preview="id_front_image" alt="Front of ID preview" hidden>
                    <p class="capture-status" data-ocr-status aria-live="polite"></p>
                </div>
                <div class="verification-capture">
                    <label for="id_back_file">ID back</label>
                    <p class="ls-hint">Photograph the back of the same ID. Its visible text will also be scanned for ID-type clues.</p>
                    <video class="camera-video" data-id-camera-video="back" playsinline autoplay muted hidden></video>
                    <div class="capture-actions">
                        <button type="button" class="sm" data-id-camera-start="back">Open camera for back</button>
                        <button type="button" class="sm" data-id-camera-take="back" hidden>Capture back</button>
                        <button type="button" class="sm gray" data-id-image-retake="back" hidden>Retake back</button>
                        <button type="button" class="sm gray" data-id-image-remove="back" hidden>Remove photo</button>
                    </div>
                    <p class="capture-status" data-id-camera-status="back" aria-live="polite"></p>
                    <label class="capture-fallback" for="id_back_file">Or upload a clear photo</label>
                    <input id="id_back_file" type="file" accept="image/jpeg,image/png" capture="environment" data-image-input="id_back_image">
                    <input type="hidden" name="id_back_image" data-image-value="id_back_image" data-required-image>
                    <img class="capture-preview" data-preview="id_back_image" alt="Back of ID preview" hidden>
                </div>
                <input type="hidden" name="id_type_scan" data-id-type-scan>
                <p class="capture-status id-type-scan-status" data-id-type-scan-status aria-live="polite">ID type scan will appear as the photos are scanned.</p>
                <div class="id-details-form">
                    <p class="ls-hint" data-id-profile-status aria-live="polite">OCR may suggest these details from your ID. Check and correct them; fields it cannot read can be entered manually.</p>
                    <div class="id-details-name">
                        <div>
                            <label for="id_first_name">First name</label>
                            <input id="id_first_name" name="id_profile[first_name]" type="text" maxlength="100" autocomplete="given-name" data-id-profile="first_name" value="<?= htmlspecialchars($idProfile['first_name']) ?>">
                        </div>
                        <div>
                            <label for="id_middle_name">Middle name</label>
                            <input id="id_middle_name" name="id_profile[middle_name]" type="text" maxlength="100" autocomplete="additional-name" data-id-profile="middle_name" value="<?= htmlspecialchars($idProfile['middle_name']) ?>">
                        </div>
                        <div>
                            <label for="id_last_name">Last name</label>
                            <input id="id_last_name" name="id_profile[last_name]" type="text" maxlength="100" autocomplete="family-name" data-id-profile="last_name" value="<?= htmlspecialchars($idProfile['last_name']) ?>">
                        </div>
                    </div>
                    <div>
                        <label for="id_number">ID number</label>
                        <input id="id_number" name="id_profile[id_number]" type="text" maxlength="64" autocomplete="off" data-id-profile="id_number" value="<?= htmlspecialchars($idProfile['id_number']) ?>">
                    </div>
                    <div>
                        <label for="id_address">Address on ID</label>
                        <textarea id="id_address" name="id_profile[address]" maxlength="255" rows="3" autocomplete="street-address" data-id-profile="address"><?= htmlspecialchars($idProfile['address']) ?></textarea>
                    </div>
                </div>
                    <div class="registration-step-actions">
                        <button type="button" class="sm gray" data-registration-back>Back</button>
                        <button type="button" class="registration-next" data-registration-next>Next</button>
                    </div>
                </section>

                <section class="registration-step" data-registration-step="2" aria-labelledby="registration-step-2" hidden>
                    <div class="registration-step-heading">
                        <span>Step 3 of 3</span>
                        <h2 id="registration-step-2" tabindex="-1">Face check &amp; review</h2>
                        <p>Complete the live face check, review the notice, then submit your registration.</p>
                    </div>
                <div class="verification-capture">
                    <label>Face enrollment</label>
                    <p class="ls-hint">Click Start verify. Center your face and look straight at the camera, then look slightly left, slightly right, and back at the center. The photo is captured only after you return to center and creates the face enrollment for sign-in.</p>
                    <video class="camera-video" data-camera-video playsinline autoplay muted hidden></video>
                    <img class="capture-preview" data-preview="face_image" alt="Selfie preview" hidden>
                    <input type="hidden" name="face_image" data-image-value="face_image" data-required-image>
                    <input type="hidden" name="face_descriptor" data-face-descriptor>
                    <div class="capture-actions">
                        <button type="button" class="sm" data-camera-start>Start verify</button>
                        <button type="button" class="sm gray" data-face-retake hidden>Retake</button>
                    </div>
                    <p class="capture-status" data-capture-status aria-live="polite"></p>
                    <p class="capture-status" data-face-status aria-live="polite"></p>
                </div>

                <label class="verification-consent"><input type="checkbox" name="face_consent" value="1" required <?= ($_POST['face_consent'] ?? '') === '1' ? 'checked' : '' ?>> I agree to store a face template so the system can compare my face at sign-in. The ID images are kept for admin review; OCR only suggests my name and ID type, which I can correct or have reviewed.</label>
                <p class="verification-notice">Face detection and ID text reading run in this browser. The center-left-right-center head-movement check is a basic liveness step and cannot prevent replayed video or guarantee identity. OCR suggestions for names, ID number, address, and ID type can be incomplete or incorrect; check and correct them. Admins can review saved details after approval. OCR does not prove ID authenticity or compare the ID photo's face with your live camera image. Verification images are sent only to this app for protected local storage and are not sent to an AI service.</p>
                <button type="submit" class="btn-block">Register <img src="assets/images/icons/arrow-right.svg" alt=""></button>
                    <div class="registration-step-actions">
                        <button type="button" class="sm gray" data-registration-back>Back to ID details</button>
                    </div>
                </section>
            </form>

            <p class="ls-alt">Already have an account? <a href="login.php">Sign in</a></p>
<?php authPageEnd();
