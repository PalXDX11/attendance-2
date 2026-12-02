<?php
/*
 * Handles every form on the dashboard (attendance, deductions, employees and registrations).
 * After saving, it stores a message and goes back to the same section,
 * so refreshing the page does not send the form again.
 * This file runs BEFORE any HTML is printed.
 */
require_once __DIR__ . '/mailer.php';   // emails for approvals and rejections
require_once __DIR__ . '/verification.php';
require_once __DIR__ . '/actions/attendance_status.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid    = $_SESSION['user_id'];
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'mark_absent':
            handleMarkAbsent($pdo, $uid);
            break;

        case 'clear_absence':
            handleClearAbsence($pdo, $uid);
            break;

        // ---------- Attendance management ----------
        case 'add_attendance':
        case 'edit_attendance':
            $isEdit = ($action === 'edit_attendance');
            $id     = (int)($_POST['id'] ?? 0);
            $reason = trim($_POST['reason'] ?? '');
            $in     = parseLocalDateTime($_POST['clock_in'] ?? '');
            $outRaw = trim($_POST['clock_out'] ?? '');
            $out    = $outRaw === '' ? null : parseLocalDateTime($outRaw);

            $old = null;
            if ($isEdit) {
                $stmt = $pdo->prepare("SELECT * FROM attendance_logs WHERE id = ?");
                $stmt->execute([$id]);
                $old = $stmt->fetch();
                $empId = $old ? (int)$old['employee_id'] : 0;
                // Keep the original seconds when the minute was not changed (the form only shows minutes)
                if ($old && $in  && substr($in, 0, 16)  === substr($old['clock_in'], 0, 16))  $in  = $old['clock_in'];
                if ($old && $out && $old['clock_out'] && substr($out, 0, 16) === substr($old['clock_out'], 0, 16)) $out = $old['clock_out'];
            } else {
                $empId = (int)($_POST['employee_id'] ?? 0);
            }

            $stmt = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
            $stmt->execute([$empId]);
            $emp = $stmt->fetch();
            $limit = date('Y-m-d H:i:s', time() + 300);   // small allowance for clock differences

            if (!$emp || ($isEdit && !$old)) {
                setFlash('attendance', 'error', $isEdit ? 'Attendance record not found.' : 'Employee not found.');
            } elseif (!$in) {
                setFlash('attendance', 'error', 'Clock in date and time is required.');
            } elseif ($outRaw !== '' && !$out) {
                setFlash('attendance', 'error', 'Clock out date and time is not valid.');
            } elseif ($out && $out <= $in) {
                setFlash('attendance', 'error', 'Clock out must be after clock in.');
            } elseif ($in > $limit || ($out && $out > $limit)) {
                setFlash('attendance', 'error', 'Times cannot be in the future.');
            } elseif ($reason === '') {
                setFlash('attendance', 'error', 'Reason is required so the change can be audited.');
            } elseif (attendanceOverlaps($pdo, $empId, $in, $out, $id)) {
                setFlash('attendance', 'error', "That shift overlaps another shift of {$emp['name']}.");
            } else {
                $range = "$in -> " . ($out ?? 'open');
                if ($isEdit) {
                    $pdo->prepare("UPDATE attendance_logs SET clock_in = ?, clock_out = ? WHERE id = ?")->execute([$in, $out, $id]);
                    logAction($pdo, $uid, 'edit_attendance', "{$emp['name']}: shift #$id " . $old['clock_in'] . ' -> ' . ($old['clock_out'] ?? 'open') . " changed to $range. Reason: $reason");
                    setFlash('attendance', 'success', "Shift of {$emp['name']} was updated.");
                } else {
                    $pdo->prepare("INSERT INTO attendance_logs (employee_id, clock_in, clock_out) VALUES (?, ?, ?)")->execute([$empId, $in, $out]);
                    logAction($pdo, $uid, 'add_attendance', "{$emp['name']}: manual shift $range. Reason: $reason");
                    setFlash('attendance', 'success', "Manual shift added for {$emp['name']}.");
                }
            }
            redirectToSection('attendance');
            break;

        case 'end_shift':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT a.id, a.clock_in, e.name FROM attendance_logs a
                JOIN employees e ON e.id = a.employee_id
                WHERE a.id = ? AND a.clock_out IS NULL
            ");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) {
                $pdo->prepare("UPDATE attendance_logs SET clock_out = NOW() WHERE id = ?")->execute([$id]);
                logAction($pdo, $uid, 'end_shift', "{$row['name']}: shift #$id (in {$row['clock_in']}) clocked out by admin");
                setFlash('attendance', 'success', "{$row['name']} was clocked out.");
            } else {
                setFlash('attendance', 'error', 'That shift is not open anymore.');
            }
            redirectToSection('attendance');
            break;

        case 'delete_attendance':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("
                SELECT a.clock_in, a.clock_out, e.name FROM attendance_logs a
                JOIN employees e ON e.id = a.employee_id
                WHERE a.id = ?
            ");
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if ($row) {
                $pdo->prepare("DELETE FROM attendance_logs WHERE id = ?")->execute([$id]);
                logAction($pdo, $uid, 'delete_attendance', "{$row['name']}: deleted shift #$id ({$row['clock_in']} -> " . ($row['clock_out'] ?? 'open') . ")");
                setFlash('attendance', 'success', "Shift of {$row['name']} was deleted.");
            } else {
                setFlash('attendance', 'error', 'Attendance record not found.');
            }
            redirectToSection('attendance');
            break;

        // ---------- Registrations (employee sign-ups) ----------
        case 'approve_registration':
            $id    = (int)($_POST['id'] ?? 0);
            $empId = (int)($_POST['employee_id'] ?? 0);

            $stmt = $pdo->prepare("SELECT * FROM registrations WHERE id = ? AND status = 'pending'");
            $stmt->execute([$id]);
            $reg = $stmt->fetch();
            $stmt = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
            $stmt->execute([$empId]);
            $emp = $stmt->fetch();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM users WHERE employee_id = ?");
            $stmt->execute([$empId]);
            $hasLogin = (int)$stmt->fetchColumn() > 0;

            if (!$reg) {
                setFlash('registrations', 'error', 'That registration is not waiting anymore.');
            } elseif (!$emp) {
                setFlash('registrations', 'error', 'Select the employee this account belongs to.');
            } elseif ($hasLogin) {
                setFlash('registrations', 'error', "{$emp['name']} already has a login.");
            } else {
                $registrationVerification = readVerificationMetadata('registrations', $id);
                $submittedIdProfile = normalizeRegistrationIdProfile($registrationVerification['id_profile'] ?? []);
                $hasSubmittedIdDetails = count(array_filter($submittedIdProfile, function ($value) {
                    return $value !== '';
                })) > 0;
                $previousIdProfile = $hasSubmittedIdDetails ? readEmployeeIdProfile($empId) : null;
                $pdo->beginTransaction();
                $faceTemplateSaved = false;
                $employeeIdProfileSaved = false;
                $approvalError = null;
                try {
                    $pdo->prepare("INSERT INTO users (username, email, password_hash, role, employee_id) VALUES (?, ?, ?, 'employee', ?)")
                        ->execute([$reg['username'], $reg['email'], $reg['password_hash'], $empId]);
                    $newUserId = (int)$pdo->lastInsertId();
                    // This approval is an explicit admin override for duplicate faces.
                    saveUserFaceTemplateFromRegistration($id, $newUserId, $empId, $pdo, true);
                    $faceTemplateSaved = true;
                    if ($hasSubmittedIdDetails) {
                        $employeeIdProfileSaved = true;
                        saveEmployeeIdProfile($empId, $registrationVerification['id_type'], $submittedIdProfile);
                    }
                    $pdo->prepare("UPDATE registrations SET status = 'approved', employee_id = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?")
                        ->execute([$empId, $uid, date('Y-m-d H:i:s'), $id]);
                    $pdo->commit();
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $approvalError = 'The username or email is already used by another account.';
                } catch (InvalidArgumentException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    $approvalError = $e->getMessage();
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    error_log('Registration approval face enrollment failed: ' . $e->getMessage());
                    $approvalError = 'The registration could not be approved because its face enrollment could not be saved. Ask the employee to register again.';
                }
                if ($approvalError !== null) {
                    if ($employeeIdProfileSaved) {
                        try {
                            if ($previousIdProfile) {
                                saveEmployeeIdProfile(
                                    $empId,
                                    $previousIdProfile['id_type'],
                                    $previousIdProfile['details']
                                );
                            } else {
                                deleteEmployeeIdProfile($empId);
                            }
                        } catch (Throwable $e) {
                            error_log('Employee ID details rollback failed: ' . $e->getMessage());
                            $approvalError .= ' Previously saved employee ID details could not be restored; contact support.';
                        }
                    }
                    if ($faceTemplateSaved) {
                        try {
                            deleteUserFaceTemplate($newUserId);
                        } catch (Throwable $e) {
                            error_log('Uncommitted face enrollment cleanup failed: ' . $e->getMessage());
                            $approvalError .= ' Face data cleanup also needs administrator attention.';
                        }
                    }
                    setFlash('registrations', 'error', $approvalError);
                } else {
                    try {
                        deleteEmployeeFaceTemplate($empId);
                    } catch (Throwable $e) {
                        error_log('Enrolled employee face cleanup failed: ' . $e->getMessage());
                        $approvalError = 'The account was approved, but the temporary employee face enrollment could not be removed. Contact support.';
                    }
                    deleteRegistrationVerification($id);
                    logAction($pdo, $uid, 'approve_registration', "{$reg['full_name']} ({$reg['email']}) approved as {$emp['name']}, username {$reg['username']}");
                    [$html, $text] = mailTemplate('Your account is approved', [
                        "Hi {$reg['full_name']}, the admin approved your registration.",
                        'You can sign in now with your username or email and the password you chose.',
                    ], 'Sign in', appBaseUrl() . '/login.php');
                    $mailed = sendMail($reg['email'], 'Your account is approved', $html, $text);
                    setFlash('registrations', $approvalError === null ? 'success' : 'error',
                        "{$reg['full_name']} was approved and linked to {$emp['name']}."
                        . ($approvalError === null && !$mailed ? ' (The approval email could not be sent.)' : '')
                        . ($approvalError !== null ? ' ' . $approvalError : ''));
                }
            }
            redirectToSection('registrations');
            break;

        case 'reject_registration':
            $id     = (int)($_POST['id'] ?? 0);
            $reason = mb_substr(trim($_POST['reason'] ?? ''), 0, 255);
            $stmt = $pdo->prepare("SELECT * FROM registrations WHERE id = ? AND status = 'pending'");
            $stmt->execute([$id]);
            $reg = $stmt->fetch();
            if ($reg) {
                $pdo->prepare("UPDATE registrations SET status = 'rejected', reject_reason = ?, reviewed_by = ?, reviewed_at = ? WHERE id = ?")
                    ->execute([$reason !== '' ? $reason : null, $uid, date('Y-m-d H:i:s'), $id]);
                deleteRegistrationVerification($id);
                logAction($pdo, $uid, 'reject_registration', "{$reg['full_name']} ({$reg['email']}) rejected" . ($reason !== '' ? ". Reason: $reason" : ''));

                [$html, $text] = mailTemplate('Your registration was not approved', array_filter([
                    "Hi {$reg['full_name']}, the admin did not approve your registration.",
                    $reason !== '' ? "Reason: $reason" : '',
                    'Please talk to your manager if you think this is a mistake.',
                ]));
                $mailed = sendMail($reg['email'], 'Your registration was not approved', $html, $text);
                setFlash('registrations', 'success', "Registration of {$reg['full_name']} was rejected." . ($mailed ? '' : ' (The email could not be sent.)'));
            } else {
                setFlash('registrations', 'error', 'That registration is not waiting anymore.');
            }
            redirectToSection('registrations');
            break;

        case 'add_admin':
            $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
            $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $confirm = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
            $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
            $faceImage = is_string($_POST['face_image'] ?? null) ? $_POST['face_image'] : '';
            $faceDescriptor = $_POST['face_descriptor'] ?? '';

            if (!preg_match('/^[A-Za-z0-9._-]{3,50}$/', $username)) {
                setFlash('admins', 'error', 'Username must be 3-50 characters and use only letters, numbers, dots, underscores, or hyphens.');
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                setFlash('admins', 'error', 'Enter a valid email address.');
            } elseif (strlen($password) < 8) {
                setFlash('admins', 'error', 'The new admin password must be at least 8 characters.');
            } elseif ($password !== $confirm) {
                setFlash('admins', 'error', 'The new passwords do not match.');
            } elseif ($faceImage === '') {
                setFlash('admins', 'error', 'Complete the new admin’s live face enrollment before creating the account.');
            } else {
                try {
                    decodeVerificationImage($faceImage);
                    $faceDescriptor = normalizeFaceDescriptor($faceDescriptor);
                    assertFaceDescriptorUnique($pdo, null, $faceDescriptor, null, 'admin');
                } catch (Throwable $e) {
                    if ($e instanceof InvalidArgumentException) {
                        setFlash('admins', 'error', $e->getMessage());
                    } else {
                        error_log('Admin face enrollment validation failed: ' . $e->getMessage());
                        setFlash('admins', 'error', 'The face enrollment could not be validated. Please try again.');
                    }
                    redirectToSection('admins');
                    break;
                }

                $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ? AND role = 'admin' AND is_active = 1");
                $stmt->execute([$uid]);
                $currentAdmin = $stmt->fetch();

                if (!$currentAdmin || !password_verify($currentPassword, $currentAdmin['password_hash'])) {
                    setFlash('admins', 'error', 'Enter your current admin password to authorize this change.');
                } else {
                    $stmt = $pdo->prepare("
                        SELECT id FROM users
                        WHERE username = ? OR email = ? OR username = ? OR email = ?
                        LIMIT 1
                    ");
                    $stmt->execute([$username, $email, $email, $username]);
                    if ($stmt->fetch()) {
                        setFlash('admins', 'error', 'That username or email is already in use.');
                    } else {
                        $pdo->beginTransaction();
                        $newUserId = null;
                        $faceTemplateSaved = false;
                        try {
                            $pdo->prepare("
                                INSERT INTO users (username, email, password_hash, role, employee_id)
                                VALUES (?, ?, ?, 'admin', NULL)
                            ")->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT)]);
                            $newUserId = (int)$pdo->lastInsertId();
                            saveUserFaceTemplate($newUserId, $faceDescriptor);
                            $faceTemplateSaved = true;
                            logAction($pdo, $uid, 'add_admin', "Created admin account $username ($email)");
                            $pdo->commit();
                            setFlash('admins', 'success', "Admin account $username was created with its face enrollment.");
                        } catch (InvalidArgumentException $e) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            if ($faceTemplateSaved && $newUserId !== null) {
                                try {
                                    deleteUserFaceTemplate($newUserId);
                                } catch (Throwable $cleanupError) {
                                    error_log('New admin face cleanup failed: ' . $cleanupError->getMessage());
                                }
                            }
                            setFlash('admins', 'error', $e->getMessage());
                        } catch (PDOException $e) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            if ($faceTemplateSaved && $newUserId !== null) {
                                try {
                                    deleteUserFaceTemplate($newUserId);
                                } catch (Throwable $cleanupError) {
                                    error_log('New admin face cleanup failed: ' . $cleanupError->getMessage());
                                }
                            }
                            if (($e->errorInfo[1] ?? null) !== 1062) {
                                throw $e;
                            }
                            setFlash('admins', 'error', 'That username or email is already in use.');
                        } catch (Throwable $e) {
                            if ($pdo->inTransaction()) $pdo->rollBack();
                            if ($faceTemplateSaved && $newUserId !== null) {
                                try {
                                    deleteUserFaceTemplate($newUserId);
                                } catch (Throwable $cleanupError) {
                                    error_log('New admin face cleanup failed: ' . $cleanupError->getMessage());
                                }
                            }
                            error_log('Admin account creation failed: ' . $e->getMessage());
                            setFlash('admins', 'error', 'The admin account and face enrollment could not be saved. Please try again.');
                        }
                    }
                }
            }
            redirectToSection('admins');
            break;

        // ---------- Employees and deductions ----------
        case 'add_deduction':
            $empId  = (int)($_POST['employee_id'] ?? 0);
            $amount = (float)($_POST['amount'] ?? 0);
            $reason = trim($_POST['reason'] ?? '');

            $stmt = $pdo->prepare("SELECT name, status FROM employees WHERE id = ?");
            $stmt->execute([$empId]);
            $emp = $stmt->fetch();

            if (!$emp || $emp['status'] !== 'active') {
                setFlash('deductions', 'error', 'Employee not found.');
            } elseif ($amount <= 0) {
                setFlash('deductions', 'error', 'Amount must be greater than 0.');
            } elseif ($reason === '') {
                setFlash('deductions', 'error', 'Reason is required.');
            } else {
                $pdo->prepare("INSERT INTO deductions (employee_id, amount, reason, applied_by) VALUES (?, ?, ?, ?)")
                    ->execute([$empId, $amount, $reason, $uid]);
                logAction($pdo, $uid, 'add_deduction', "{$emp['name']}: -" . number_format($amount, 2) . " ($reason)");
                setFlash('deductions', 'success', "Deduction of ₱" . number_format($amount, 2) . " applied to {$emp['name']}.");
            }
            redirectToSection('deductions');
            break;

        case 'add':
            $name = trim($_POST['name'] ?? '');
            $rate = (float)$_POST['hourly_rate'];
            if ($name === '') {
                setFlash('employees', 'error', 'Employee name is required.');
            } elseif ($rate < 0) {
                setFlash('employees', 'error', 'Rate cannot be negative.');
            } else {
                try {
                    $pdo->prepare("INSERT INTO employees (name, fingerprint_id, hourly_rate) VALUES (?, NULL, ?)")
                        ->execute([$name, $rate]);
                    logAction($pdo, $uid, 'add_employee', "Added $name (fingerprint enrollment pending, rate $rate)");
                    setFlash('employees', 'success', "$name was added. Enroll their fingerprint from the employee list.");
                } catch (Throwable $e) {
                    error_log('Employee account creation failed: ' . $e->getMessage());
                    setFlash('employees', 'error', 'The employee could not be saved. Please try again.');
                }
            }
            redirectToSection('employees');
            break;

        case 'start_fingerprint_enrollment':
            $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $fid = filter_var($_POST['fingerprint_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 127]]);

            if ($id === false || $fid === false) {
                setFlash('employees', 'error', 'Enter an employee and an unused sensor slot from 1 to 127.');
                redirectToSection('employees');
            }

            $lock = (int)$pdo->query("SELECT GET_LOCK('attendance_fingerprint_enrollment', 3)")->fetchColumn();
            if ($lock !== 1) {
                setFlash('employees', 'error', 'Another fingerprint enrollment request is being processed. Try again shortly.');
                redirectToSection('employees');
            }

            try {
                $stmt = $pdo->prepare("SELECT name, status, fingerprint_id FROM employees WHERE id = ?");
                $stmt->execute([$id]);
                $emp = $stmt->fetch();

                if (!$emp || $emp['status'] !== 'active') {
                    setFlash('employees', 'error', 'Choose an active employee before enrolling a fingerprint.');
                } elseif ((int)($emp['fingerprint_id'] ?? 0) === $fid) {
                    setFlash('employees', 'error', 'That sensor slot is already linked to this employee. Choose a different unused slot.');
                } else {
                    $stmt = $pdo->prepare("SELECT id FROM employees WHERE fingerprint_id = ? AND id <> ? LIMIT 1");
                    $stmt->execute([$fid, $id]);
                    if ($stmt->fetch()) {
                        setFlash('employees', 'error', 'That fingerprint ID is already linked to another employee.');
                    } else {
                        $pdo->beginTransaction();
                        $active = $pdo->query("
                            SELECT id FROM fingerprint_enrollment_jobs
                            WHERE status IN ('queued', 'enrolling')
                            LIMIT 1 FOR UPDATE
                        ")->fetch();
                        if ($active) {
                            $pdo->rollBack();
                            setFlash('employees', 'error', 'An enrollment is already in progress. Complete it before starting another.');
                        } else {
                            $pdo->prepare("
                                INSERT INTO fingerprint_enrollment_jobs
                                    (employee_id, requested_by, fingerprint_id, status)
                                VALUES (?, ?, ?, 'queued')
                            ")->execute([$id, $uid, $fid]);
                            logAction($pdo, $uid, 'start_fingerprint_enrollment', "{$emp['name']}: enrollment requested for sensor slot $fid");
                            $pdo->commit();
                            setFlash('employees', 'success', "Enrollment started for {$emp['name']}. Place the same finger on the R307 twice when prompted.");
                        }
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            } finally {
                $pdo->query("SELECT RELEASE_LOCK('attendance_fingerprint_enrollment')");
            }
            redirectToSection('employees');
            break;

        case 'update_fingerprint':
            setFlash('employees', 'error', 'Fingerprint IDs must be enrolled on the connected sensor before they can be linked.');
            redirectToSection('employees');
            break;

        case 'update_rate':
            $id   = (int)$_POST['id'];
            $rate = (float)$_POST['hourly_rate'];
            if ($rate < 0) {
                setFlash('employees', 'error', 'Rate cannot be negative.');
            } else {
                $stmt = $pdo->prepare("SELECT name, hourly_rate FROM employees WHERE id = ?");
                $stmt->execute([$id]);
                $emp = $stmt->fetch();
                if ($emp) {
                    $pdo->prepare("UPDATE employees SET hourly_rate = ? WHERE id = ?")->execute([$rate, $id]);
                    logAction($pdo, $uid, 'update_rate', "{$emp['name']}: {$emp['hourly_rate']} -> $rate");
                    setFlash('employees', 'success', "Updated rate for {$emp['name']}.");
                }
            }
            redirectToSection('employees');
            break;

        case 'toggle_status':
            $id = (int)$_POST['id'];
            $stmt = $pdo->prepare("SELECT name, status FROM employees WHERE id = ?");
            $stmt->execute([$id]);
            $emp = $stmt->fetch();
            if ($emp) {
                $new = $emp['status'] === 'active' ? 'inactive' : 'active';
                $pdo->prepare("UPDATE employees SET status = ? WHERE id = ?")->execute([$new, $id]);
                logAction($pdo, $uid, 'set_status', "{$emp['name']}: {$emp['status']} -> $new");
                setFlash('employees', 'success', "{$emp['name']} is now $new.");
            }
            redirectToSection('employees');
            break;

        case 'delete_employee':
            $id = (int)($_POST['id'] ?? 0);
            $stmt = $pdo->prepare("SELECT name FROM employees WHERE id = ?");
            $stmt->execute([$id]);
            $emp = $stmt->fetch();

            $stmt = $pdo->prepare("SELECT COUNT(*) FROM attendance_logs WHERE employee_id = ?");
            $stmt->execute([$id]);
            $shifts = (int)$stmt->fetchColumn();
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM deductions WHERE employee_id = ?");
            $stmt->execute([$id]);
            $deductions = (int)$stmt->fetchColumn();

            if (!$emp) {
                setFlash('employees', 'error', 'Employee not found.');
            } elseif ($shifts > 0 || $deductions > 0) {
                setFlash('employees', 'error', "{$emp['name']} has {$shifts} attendance and {$deductions} deduction record(s). To preserve payroll history, only employees without those records can be deleted.");
            } else {
                $pdo->beginTransaction();
                try {
                    $stmt = $pdo->prepare("SELECT id FROM users WHERE employee_id = ? AND role = 'employee'");
                    $stmt->execute([$id]);
                    $employeeUsers = $stmt->fetchAll();
                    $stmt = $pdo->prepare("SELECT id FROM registrations WHERE employee_id = ?");
                    $stmt->execute([$id]);
                    $employeeRegistrations = $stmt->fetchAll();
                    foreach ($employeeUsers as $u) {
                        $pdo->prepare("DELETE FROM password_resets WHERE user_id = ?")->execute([$u['id']]);
                    }
                    $pdo->prepare("DELETE FROM daily_attendance_status WHERE employee_id = ?")->execute([$id]);
                    $pdo->prepare("DELETE FROM users WHERE employee_id = ? AND role = 'employee'")->execute([$id]);
                    $pdo->prepare("DELETE FROM registrations WHERE employee_id = ?")->execute([$id]);
                    $pdo->prepare("DELETE FROM employees WHERE id = ?")->execute([$id]);
                    $pdo->commit();
                    $privateDataCleanupFailed = false;
                    foreach ($employeeUsers as $u) {
                        try {
                            deleteUserFaceTemplate($u['id']);
                            deleteLoginSelfiesForUser($u['id']);
                        } catch (Throwable $e) {
                            $privateDataCleanupFailed = true;
                            error_log('Employee biometric cleanup failed: ' . $e->getMessage());
                        }
                    }
                    foreach ($employeeRegistrations as $registration) {
                        try {
                            deleteRegistrationVerification($registration['id']);
                        } catch (Throwable $e) {
                            $privateDataCleanupFailed = true;
                            error_log('Employee registration verification cleanup failed: ' . $e->getMessage());
                        }
                    }
                    try {
                        deleteEmployeeFaceTemplate($id);
                    } catch (Throwable $e) {
                        $privateDataCleanupFailed = true;
                        error_log('Employee face enrollment cleanup failed: ' . $e->getMessage());
                    }
                    try {
                        deleteEmployeeIdProfile($id);
                    } catch (Throwable $e) {
                        $privateDataCleanupFailed = true;
                        error_log('Employee ID details cleanup failed: ' . $e->getMessage());
                    }
                    logAction($pdo, $uid, 'delete_employee', "Deleted employee {$emp['name']} (EMP-" . str_pad($id, 4, '0', STR_PAD_LEFT) . ")");
                    setFlash('employees', $privateDataCleanupFailed ? 'error' : 'success',
                        "{$emp['name']} was deleted."
                        . ($privateDataCleanupFailed ? ' Some private employee verification data could not be removed; contact support.' : ''));
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    setFlash('employees', 'error', "{$emp['name']} could not be deleted.");
                }
            }
            redirectToSection('employees');
            break;

        case 'delete_login_selfie':
            $id = $_POST['id'] ?? '';
            try {
                $review = deleteLoginSelfie($id);
                if (!$review) {
                    setFlash('registrations', 'error', 'That sign-in record was already deleted or could not be found.');
                } else {
                    logAction($pdo, $uid, 'delete_login_selfie', 'Deleted sign-in selfie record for ' . ($review['username'] ?? 'unknown user'));
                    setFlash('registrations', 'success', 'Sign-in selfie deleted.');
                }
            } catch (Throwable $e) {
                error_log('Sign-in selfie deletion failed: ' . $e->getMessage());
                setFlash('registrations', 'error', 'Could not delete that sign-in selfie. Please try again or contact support.');
            }
            redirectToSection('registrations');
            break;

    }
}
