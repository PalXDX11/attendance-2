<?php
/*
 * Section: Registrations (employees who signed up themselves)
 * Admin approves (and links the account to an employee record) or rejects.
 * Included by admin/dashboard.php.
 */
$flash = getFlash('registrations');

cleanupExpiredRegistrations($pdo);
$pending = $pdo->query("SELECT * FROM registrations WHERE status = 'pending' ORDER BY verified_at, id")->fetchAll();
$waitingEmail = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE status = 'unverified'")->fetchColumn();
$approvedCount = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE status = 'approved'")->fetchColumn();
$rejectedCount = (int)$pdo->query("SELECT COUNT(*) FROM registrations WHERE status = 'rejected'")->fetchColumn();

cleanupOldLoginSelfies();
$loginReviews = [];
$selfieDate = validDate($_GET['selfie_date'] ?? '', date('Y-m-d'));
$selfieTodayParams = ['selfie_date' => date('Y-m-d')];
if (isset($_GET['start']) && is_string($_GET['start']) && $_GET['start'] !== '') {
    $selfieTodayParams['start'] = $_GET['start'];
}
$selfieTodayUrl = 'dashboard.php?' . http_build_query($selfieTodayParams) . '#registrations';
$loginDirectory = verificationRoot() . '/logins';
foreach (glob($loginDirectory . '/*.json') ?: [] as $metadataPath) {
    $id = basename($metadataPath, '.json');
    if (!preg_match('/^[a-f0-9]{32}$/', $id)) continue;
    $contents = file_get_contents($metadataPath);
    $metadata = $contents === false ? null : json_decode($contents, true);
    if (is_array($metadata) && is_string($metadata['captured_at'] ?? null)
        && is_string($metadata['username'] ?? null)
        && validDate(substr($metadata['captured_at'], 0, 10), '') === $selfieDate) {
        $metadata['id'] = $id;
        $loginReviews[] = $metadata;
    }
}
usort($loginReviews, function ($a, $b) {
    return strcmp($b['captured_at'], $a['captured_at']);
});

// Employee records that do not have a login yet (the account can be linked to one of these)
$free = $pdo->query("
    SELECT e.id, e.name, e.status
    FROM employees e
    LEFT JOIN users u ON u.employee_id = e.id
    WHERE u.id IS NULL
    ORDER BY e.name
")->fetchAll();
foreach ($free as &$employee) {
    $employee['face_enrolled'] = readEmployeeFaceTemplate((int)$employee['id']) !== null;
}
unset($employee);

$history = $pdo->query("
    SELECT r.*, e.name AS employee_name, u.username AS reviewer
    FROM registrations r
    LEFT JOIN employees e ON e.id = r.employee_id
    LEFT JOIN users u ON u.id = r.reviewed_by
    WHERE r.status IN ('approved','rejected')
    ORDER BY r.reviewed_at DESC, r.id DESC
    LIMIT 15
")->fetchAll();
?>

<!-- Registrations Section -->
<section id="registrations" class="page-section">
    <div class="page-head">
        <span class="eyebrow">Access control</span>
        <h1>Registrations</h1>
        <p>Approve employees who registered and link each account to their employee record.</p>
    </div>

<?php if ($flash): ?>
    <div class="msg <?= $flash['type'] ?>"><?= htmlspecialchars($flash['msg']) ?></div>
<?php endif; ?>

<div class="stats">
    <div class="stat">
        <span class="label">Waiting for approval</span>
        <span class="value <?= $pending ? 'red' : '' ?>"><?= count($pending) ?></span>
    </div>
    <div class="stat">
        <span class="label">Email not confirmed yet</span>
        <span class="value"><?= $waitingEmail ?></span>
    </div>
    <div class="stat">
        <span class="label">Approved</span>
        <span class="value green"><?= $approvedCount ?></span>
    </div>
    <div class="stat">
        <span class="label">Rejected</span>
        <span class="value"><?= $rejectedCount ?></span>
    </div>
</div>

<div class="panel">
    <div class="panel-head">
        <div>
            <h3>Waiting for approval</h3>
            <span class="small">These employees confirmed their email. Link each one to their employee record, then approve.</span>
        </div>
    </div>
    <?php if ($pending): ?>
    <div class="table-wrap">
        <table>
            <tr><th>Registered as</th><th>Email / username</th><th>Confirmed</th><th>ID front / back / face</th><th>Link to employee</th><th>Decision</th></tr>
            <?php foreach ($pending as $r):
                // Pre-select the employee whose name matches what the person typed
                $guess = 0;
                foreach ($free as $f) {
                    if (mb_strtolower(trim($f['name'])) === mb_strtolower(trim($r['full_name']))) { $guess = $f['id']; break; }
                }
                $verification = readVerificationMetadata('registrations', (int)$r['id']);
                $idScanSummary = registrationIdTypeScanSummary($verification);
            ?>
            <tr>
                <td>
                    <div class="emp">
                        <span class="avatar"><?= htmlspecialchars(initials($r['full_name'])) ?></span>
                        <span class="emp-name"><?= htmlspecialchars($r['full_name']) ?></span>
                    </div>
                </td>
                <td>
                    <span class="emp-name"><?= htmlspecialchars($r['email']) ?></span>
                    <span class="emp-sub"><?= htmlspecialchars($r['username']) ?></span>
                </td>
                <td class="muted-cell nowrap"><?= date('M d, g:i A', strtotime($r['verified_at'])) ?></td>
                <td>
                    <?php if ($verification): ?>
                        <span class="emp-sub"><?= htmlspecialchars($verification['id_type'] ?? 'Philippine ID') ?></span>
                        <?php $idDetails = normalizeRegistrationIdProfile($verification['id_profile'] ?? []); ?>
                        <?php if (array_filter($idDetails)): ?>
                            <details class="employee-id-details registration-id-details">
                                <summary>Review OCR details</summary>
                                <dl>
                                    <?php foreach (['first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'id_number' => 'ID number', 'address' => 'Address'] as $field => $label): ?>
                                        <?php if ($idDetails[$field] !== ''): ?>
                                            <div><dt><?= htmlspecialchars($label) ?></dt><dd><?= nl2br(htmlspecialchars($idDetails[$field])) ?></dd></div>
                                        <?php endif; ?>
                                    <?php endforeach; ?>
                                </dl>
                                <span class="emp-sub">OCR suggestions only; verify them against both ID photos.</span>
                            </details>
                        <?php endif; ?>
                        <?php if ($idScanSummary): ?>
                            <span class="id-scan-result <?= htmlspecialchars($idScanSummary['status']) ?>">
                                <?= htmlspecialchars($idScanSummary['label']) ?>
                            </span>
                            <span class="emp-sub id-scan-details"><?= htmlspecialchars($idScanSummary['details']) ?> OCR is advisory; visually review both ID photos.</span>
                        <?php else: ?>
                            <span class="id-scan-result unclear">No ID type scan report — review photos</span>
                        <?php endif; ?>
                        <div class="verification-thumbnails">
                            <?php if (!empty($verification['id_front_image']) || !empty($verification['id_image'])): ?>
                                <a href="verification_image.php?kind=registration&amp;id=<?= (int)$r['id'] ?>&amp;type=front" target="_blank" rel="noopener">Front</a>
                            <?php endif; ?>
                            <?php if (!empty($verification['id_back_image'])): ?>
                                <a href="verification_image.php?kind=registration&amp;id=<?= (int)$r['id'] ?>&amp;type=back" target="_blank" rel="noopener">Back</a>
                            <?php endif; ?>
                            <?php if (!empty($verification['face_image'])): ?>
                                <a href="verification_image.php?kind=registration&amp;id=<?= (int)$r['id'] ?>&amp;type=face" target="_blank" rel="noopener">Face</a>
                            <?php endif; ?>
                            <?php if (empty($verification['face_descriptor'])): ?>
                                <span class="emp-sub">Face will enroll at first sign-in</span>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <span class="emp-sub">Images unavailable</span>
                    <?php endif; ?>
                </td>
                <td>
                    <form method="POST" class="inline reg-approve" id="approve-<?= $r['id'] ?>" onsubmit="return confirm('Approve this account and link it to the selected employee?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="approve_registration">
                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                        <select name="employee_id" required aria-label="Employee record">
                            <option value="">Select employee…</option>
                            <?php foreach ($free as $f): ?>
                                <option value="<?= $f['id'] ?>" <?= $f['id'] == $guess ? 'selected' : '' ?>><?= htmlspecialchars($f['name']) ?><?= $f['status'] === 'inactive' ? ' (inactive)' : '' ?><?= $f['face_enrolled'] ? ' (face pre-enrolled)' : '' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                </td>
                <td>
                    <div class="row-actions">
                        <button type="submit" form="approve-<?= $r['id'] ?>" class="sm green">Approve</button>
                        <form method="POST" class="inline" onsubmit="var r = prompt('Reason for rejecting (optional, the employee will see it):'); if (r === null) return false; this.reason.value = r; return true;">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="reject_registration">
                            <input type="hidden" name="id" value="<?= $r['id'] ?>">
                            <input type="hidden" name="reason" value="">
                            <button type="submit" class="sm danger">Reject</button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php if (!$free): ?>
        <p class="small" style="padding:14px 18px;">Every employee record already has a login. Add the employee in the Employees section first, then approve.</p>
    <?php endif; ?>
    <?php else: ?>
        <div class="empty">No registrations are waiting. New sign-ups appear here after the employee confirms their email.</div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head selfie-panel-head">
        <div>
            <h3>Recent sign-in selfies</h3>
            <span class="small">Review sign-in photos and details by date. Selfies are kept locally for up to 30 days and are for manual audit only.</span>
        </div>
        <span class="selfie-count"><?= count($loginReviews) ?> photo<?= count($loginReviews) === 1 ? '' : 's' ?></span>
    </div>
    <form method="GET" class="selfie-filter" action="dashboard.php#registrations">
        <?php if (isset($_GET['start']) && is_string($_GET['start'])): ?>
            <input type="hidden" name="start" value="<?= htmlspecialchars($_GET['start']) ?>">
        <?php endif; ?>
        <label for="selfie_date">Sign-in date</label>
        <input type="date" id="selfie_date" name="selfie_date" value="<?= htmlspecialchars($selfieDate) ?>" max="<?= date('Y-m-d') ?>">
        <button type="submit" class="sm">Show photos</button>
        <a class="btn sm gray" href="<?= htmlspecialchars($selfieTodayUrl, ENT_QUOTES) ?>">Today</a>
        <span class="selfie-date-note">Showing <?= htmlspecialchars(date('F j, Y', strtotime($selfieDate))) ?></span>
    </form>
    <?php if ($loginReviews): ?>
        <div class="verification-thumbnails login-selfie-list selfie-review-list">
            <?php foreach ($loginReviews as $review): ?>
                <article class="login-selfie selfie-review-card">
                    <a href="verification_image.php?kind=login&amp;id=<?= htmlspecialchars($review['id']) ?>&amp;type=face" target="_blank" rel="noopener">
                        <img src="verification_image.php?kind=login&amp;id=<?= htmlspecialchars($review['id']) ?>&amp;type=face" alt="Sign-in selfie for <?= htmlspecialchars($review['username']) ?>" loading="lazy">
                    </a>
                    <div class="selfie-review-details">
                        <strong><?= htmlspecialchars($review['username']) ?></strong>
                        <span class="selfie-detail-label">Account username</span>
                        <time datetime="<?= htmlspecialchars(date(DATE_ATOM, strtotime($review['captured_at']))) ?>">
                            <?= htmlspecialchars(date('g:i:s A', strtotime($review['captured_at']))) ?>
                        </time>
                        <span class="selfie-detail-label">Sign-in time</span>
                    </div>
                    <?php if (!empty($review['id_image'])): ?>
                        <a class="selfie-id-link" href="verification_image.php?kind=login&amp;id=<?= htmlspecialchars($review['id']) ?>&amp;type=id" target="_blank" rel="noopener">
                            View ID photo <span><?= htmlspecialchars($review['id_type'] ?? 'ID') ?></span>
                        </a>
                    <?php else: ?>
                        <span class="selfie-no-id">No ID photo submitted</span>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirm('Permanently delete this sign-in selfie and its associated ID photo?');">
                        <?= csrfField() ?>
                        <input type="hidden" name="action" value="delete_login_selfie">
                        <input type="hidden" name="id" value="<?= htmlspecialchars($review['id']) ?>">
                        <button type="submit" class="sm danger">Delete photo</button>
                    </form>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty">No sign-in selfies found for <?= htmlspecialchars(date('F j, Y', strtotime($selfieDate))) ?>. Choose another date to review its photos.</div>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-head">
        <div>
            <h3>Recent decisions</h3>
            <span class="small">The last 15 approved or rejected registrations.</span>
        </div>
    </div>
    <?php if ($history): ?>
    <div class="table-wrap">
        <table>
            <tr><th>Name / email</th><th>Result</th><th>Linked employee / reason</th><th>Decided</th><th>By</th></tr>
            <?php foreach ($history as $h): ?>
            <tr>
                <td>
                    <span class="emp-name"><?= htmlspecialchars($h['full_name']) ?></span>
                    <span class="emp-sub"><?= htmlspecialchars($h['email']) ?></span>
                </td>
                <td><span class="badge <?= $h['status'] === 'approved' ? 'done' : 'inactive' ?>"><?= ucfirst($h['status']) ?></span></td>
                <td class="muted-cell"><?= $h['status'] === 'approved' ? htmlspecialchars($h['employee_name'] ?? '') : htmlspecialchars($h['reject_reason'] ?: 'No reason given') ?></td>
                <td class="muted-cell nowrap"><?= date('M d, Y', strtotime($h['reviewed_at'])) ?></td>
                <td class="muted-cell"><?= htmlspecialchars($h['reviewer'] ?? '') ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
    </div>
    <?php else: ?>
        <div class="empty">No decisions yet.</div>
    <?php endif; ?>
</div>
</section>
