<?php
function handleMarkAbsent($pdo, $userId) {
    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $dates = $pdo->query("SELECT CURDATE() AS today, DATE_ADD(CURDATE(), INTERVAL 1 DAY) AS tomorrow")->fetch();
    $today = $dates['today'];

    $stmt = $pdo->prepare("SELECT name FROM employees WHERE id = ? AND status = 'active'");
    $stmt->execute([$employeeId]);
    $employee = $stmt->fetch();

    $stmt = $pdo->prepare("
        SELECT MIN(clock_in) FROM attendance_logs
        WHERE employee_id = ? AND clock_in >= ? AND clock_in < ?
    ");
    $stmt->execute([$employeeId, $today . ' 00:00:00', $dates['tomorrow'] . ' 00:00:00']);
    $clockIn = $stmt->fetchColumn();

    if (!$employee) {
        setFlash('overview', 'error', 'Select an active employee.');
    } elseif ($clockIn !== false && $clockIn !== null) {
        setFlash('overview', 'error', "{$employee['name']} already has an attendance record today and cannot be marked absent.");
    } else {
        $pdo->prepare("
            INSERT INTO daily_attendance_status
                (employee_id, attendance_date, status, marked_by, created_at, updated_at)
            VALUES (?, ?, 'absent', ?, NOW(), NOW())
            ON DUPLICATE KEY UPDATE status = 'absent', marked_by = VALUES(marked_by), updated_at = NOW()
        ")->execute([$employeeId, $today, $userId]);
        logAction($pdo, $userId, 'mark_absent', "{$employee['name']} marked absent for $today");
        setFlash('overview', 'success', "{$employee['name']} was marked absent for today.");
    }

    redirectToSection('overview');
}

function handleClearAbsence($pdo, $userId) {
    $employeeId = (int)($_POST['employee_id'] ?? 0);
    $today = $pdo->query("SELECT CURDATE()")->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT e.name FROM employees e
        JOIN daily_attendance_status s ON s.employee_id = e.id
        WHERE e.id = ? AND e.status = 'active'
          AND s.attendance_date = ? AND s.status = 'absent'
    ");
    $stmt->execute([$employeeId, $today]);
    $employee = $stmt->fetch();

    if ($employee) {
        $pdo->prepare("
            DELETE FROM daily_attendance_status
            WHERE employee_id = ? AND attendance_date = ? AND status = 'absent'
        ")->execute([$employeeId, $today]);
        logAction($pdo, $userId, 'clear_absence', "{$employee['name']}: absence mark removed for $today");
        setFlash('overview', 'success', "Absence mark removed for {$employee['name']}.");
    } else {
        setFlash('overview', 'error', 'That absence mark was not found.');
    }

    redirectToSection('overview');
}
