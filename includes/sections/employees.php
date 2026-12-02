<?php
/*
 * Section: Employees (list, rates, add, activate/deactivate, delete)
 * Included by admin/dashboard.php.
 */
$flash = getFlash('employees');

$employees = $pdo->query("
    SELECT e.*,
           (SELECT COUNT(*) FROM attendance_logs a WHERE a.employee_id = e.id) AS shift_count,
           (SELECT COUNT(*) FROM deductions d WHERE d.employee_id = e.id) AS deduction_count,
           (SELECT j.status FROM fingerprint_enrollment_jobs j WHERE j.employee_id = e.id ORDER BY j.id DESC LIMIT 1) AS enrollment_status,
           (SELECT j.fingerprint_id FROM fingerprint_enrollment_jobs j WHERE j.employee_id = e.id ORDER BY j.id DESC LIMIT 1) AS enrollment_fingerprint_id,
           (SELECT j.error_message FROM fingerprint_enrollment_jobs j WHERE j.employee_id = e.id ORDER BY j.id DESC LIMIT 1) AS enrollment_error,
           (SELECT u.id FROM users u WHERE u.employee_id = e.id AND u.role = 'employee' LIMIT 1) AS user_id
    FROM employees e ORDER BY e.id
")->fetchAll();
foreach ($employees as &$employee) {
    $employee['face_enrolled'] = readEmployeeFaceTemplate((int)$employee['id']) !== null;
    if (!$employee['face_enrolled'] && $employee['user_id'] !== null) {
        $employee['face_enrolled'] = readUserFaceTemplate((int)$employee['user_id']) !== null;
    }
}
unset($employee);
?>

<!-- Employees Section -->
<section id="employees" class="page-section">
    <div class="page-head">
        <span class="eyebrow">Payroll administration</span>
        <h1>Employees</h1>
        <p>Add employees, enroll fingerprints using the connected R307 scanner, edit hourly rates, and activate or deactivate accounts. Employees can be deleted only when they have no attendance or deduction records.</p>
    </div>

<?php if ($flash): ?>
    <div class="msg <?= $flash['type'] ?>"><?= htmlspecialchars($flash['msg']) ?></div>
<?php endif; ?>

<div class="split-rates">
    <div class="panel">
        <div class="panel-head">
            <div>
                <h3>Employees</h3>
                <span class="small">Showing <?= count($employees) ?> employees</span>
            </div>
        </div>
        <div class="table-wrap">
            <table class="employees-table">
                <tr><th>Employee / ID</th><th>Face</th><th>Fingerprint</th><th>Base rate</th><th>Status</th><th>Actions</th></tr>
                <?php foreach ($employees as $e): ?>
                <tr class="<?= $e['status'] === 'inactive' ? 'inactive' : '' ?>">
                    <td>
                        <div class="emp">
                            <span class="avatar"><?= htmlspecialchars(initials($e['name'])) ?></span>
                            <div>
                                <span class="emp-name"><?= htmlspecialchars($e['name']) ?></span>
                                <span class="emp-sub">EMP-<?= str_pad($e['id'], 4, '0', STR_PAD_LEFT) ?></span>
                                <?php $idProfile = readEmployeeIdProfile((int)$e['id']); ?>
                                <?php if ($idProfile): ?>
                                    <details class="employee-id-details">
                                        <summary>View saved ID details</summary>
                                        <span class="emp-sub"><?= htmlspecialchars($idProfile['id_type'] ?? 'Philippine ID') ?> · Admin only</span>
                                        <dl>
                                            <?php foreach (['first_name' => 'First name', 'middle_name' => 'Middle name', 'last_name' => 'Last name', 'id_number' => 'ID number', 'address' => 'Address'] as $field => $label): ?>
                                                <?php if (($idProfile['details'][$field] ?? '') !== ''): ?>
                                                    <div><dt><?= htmlspecialchars($label) ?></dt><dd><?= nl2br(htmlspecialchars($idProfile['details'][$field])) ?></dd></div>
                                                <?php endif; ?>
                                            <?php endforeach; ?>
                                        </dl>
                                        <span class="emp-sub">Employee-submitted OCR details; confirm accuracy with the ID.</span>
                                    </details>
                                <?php endif; ?>
                            </div>
                        </div>
                    </td>
                    <td><?= $e['face_enrolled'] ? 'Enrolled' : 'Not enrolled' ?></td>
                    <td>
                        <div class="emp-name">
                            <?= $e['fingerprint_id'] !== null ? 'Linked ID #' . (int)$e['fingerprint_id'] : 'Not linked' ?>
                        </div>
                        <?php if (in_array($e['enrollment_status'], ['queued', 'enrolling'], true)): ?>
                            <span class="emp-sub">Enrollment <?= $e['enrollment_status'] === 'queued' ? 'waiting for device' : 'in progress' ?> · ID #<?= (int)$e['enrollment_fingerprint_id'] ?></span>
                        <?php elseif ($e['enrollment_status'] === 'failed'): ?>
                            <span class="emp-sub">Last enrollment failed: <?= htmlspecialchars($e['enrollment_error'] ?? 'Try again with an unused sensor ID.') ?></span>
                        <?php endif; ?>
                        <form method="POST" class="inline rate-form">
                            <?= csrfField() ?>
                            <input type="hidden" name="action" value="start_fingerprint_enrollment">
                            <input type="hidden" name="id" value="<?= (int)$e['id'] ?>">
                            <input type="number" min="1" max="127" name="fingerprint_id" placeholder="Sensor slot (1-127)" required aria-label="New sensor slot for <?= htmlspecialchars($e['name']) ?>" <?= $e['status'] !== 'active' ? 'disabled' : '' ?>>
                            <button type="submit" class="sm soft" <?= $e['status'] !== 'active' ? 'disabled' : '' ?>>Enroll &amp; link</button>
                        </form>
                    </td>
                    <td>
                        <form method="POST" class="inline rate-form">
<?= csrfField() ?>
                            <input type="hidden" name="action" value="update_rate">
                            <input type="hidden" name="id" value="<?= $e['id'] ?>">
                            ₱<input type="number" step="0.01" min="0" name="hourly_rate" value="<?= $e['hourly_rate'] ?>" required>
                            <span class="per">/ hr</span>
                            <button type="submit" class="sm soft">Save</button>
                        </form>
                    </td>
                    <td><span class="badge <?= $e['status'] ?>"><?= ucfirst($e['status']) ?></span></td>
                    <td>
                        <div class="row-actions">
                            <form method="POST" class="inline" onsubmit="return confirm('Are you sure?');">
<?= csrfField() ?>
                                <input type="hidden" name="action" value="toggle_status">
                                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                                <?php if ($e['status'] === 'active'): ?>
                                    <button type="submit" class="sm gray">Deactivate</button>
                                <?php else: ?>
                                    <button type="submit" class="sm green">Activate</button>
                                <?php endif; ?>
                            </form>
                            <?php $canDelete = (int)$e['shift_count'] === 0 && (int)$e['deduction_count'] === 0; ?>
                            <form method="POST" class="inline" onsubmit="return confirm('Permanently delete <?= htmlspecialchars(addslashes($e['name']), ENT_QUOTES) ?> and its account details? This cannot be undone.');">
<?= csrfField() ?>
                                <input type="hidden" name="action" value="delete_employee">
                                <input type="hidden" name="id" value="<?= $e['id'] ?>">
                                <button type="submit" class="sm danger" <?= $canDelete ? '' : 'disabled title="Cannot delete: attendance or deduction records exist."' ?>>Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
        </div>
    </div>

    <div class="panel">
        <div class="panel-head">
            <div>
                <h3>Add employee</h3>
                <span class="small">Add the employee details here, then enroll their fingerprint from the employee list.</span>
            </div>
        </div>
        <form method="POST" class="panel-body form-stack">
<?= csrfField() ?>
            <input type="hidden" name="action" value="add">
            <div class="field">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" placeholder="Name" required>
            </div>
            <div class="field">
                <label for="hourly_rate">Base rate (₱/hr)</label>
                <input type="number" step="0.01" min="0" id="hourly_rate" name="hourly_rate" placeholder="Rate/hr" value="50" required>
            </div>
            <button type="submit" class="btn-block">Add Employee</button>
        </form>
    </div>
</div>
</section>
