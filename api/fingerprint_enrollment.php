<?php
require_once __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$config = require '../config.php';
$expectedToken = $config['fingerprint_device_token'] ?? '';
$providedToken = $_SERVER['HTTP_X_DEVICE_TOKEN'] ?? '';
if (!is_string($expectedToken) || $expectedToken === '') {
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Fingerprint device token is not configured.']);
    exit;
}
if (!is_string($providedToken) || !hash_equals($expectedToken, $providedToken)) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized device.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $lock = (int)$pdo->query("SELECT GET_LOCK('attendance_fingerprint_enrollment', 3)")->fetchColumn();
    if ($lock !== 1) {
        http_response_code(503);
        echo json_encode(['status' => 'error', 'message' => 'Enrollment queue is busy.']);
        exit;
    }

    try {
        $pdo->beginTransaction();
        $pdo->exec("
            UPDATE fingerprint_enrollment_jobs
            SET status = 'failed', error_message = 'Device stopped responding; start a new enrollment.'
            WHERE status = 'enrolling' AND updated_at < DATE_SUB(NOW(), INTERVAL 5 MINUTE)
        ");
        $pdo->exec("
            UPDATE fingerprint_enrollment_jobs j
            LEFT JOIN employees e ON e.id = j.employee_id
            SET j.status = 'failed', j.error_message = 'Employee is no longer active.'
            WHERE j.status = 'queued' AND (e.id IS NULL OR e.status <> 'active')
        ");

        $job = $pdo->query("
            SELECT j.id, j.employee_id, j.fingerprint_id, e.name
            FROM fingerprint_enrollment_jobs j
            JOIN employees e ON e.id = j.employee_id
            WHERE j.status = 'queued' AND e.status = 'active'
            ORDER BY j.id
            LIMIT 1 FOR UPDATE
        ")->fetch();

        if ($job) {
            $stmt = $pdo->prepare("UPDATE fingerprint_enrollment_jobs SET status = 'enrolling', error_message = NULL WHERE id = ?");
            $stmt->execute([$job['id']]);
        }
        $pdo->commit();
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('attendance_fingerprint_enrollment')");
    }
    if (!$job) {
        echo json_encode(['status' => 'idle']);
    } else {
        echo json_encode([
            'status' => 'enroll',
            'job_id' => (int)$job['id'],
            'fingerprint_id' => (int)$job['fingerprint_id'],
            'employee_name' => $job['name'],
        ]);
    }
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: GET, POST');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$jobId = filter_var($_POST['job_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$result = $_POST['result'] ?? '';
if ($jobId === false || !in_array($result, ['success', 'failed'], true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid enrollment result.']);
    exit;
}

$pdo->beginTransaction();
$stmt = $pdo->prepare("SELECT * FROM fingerprint_enrollment_jobs WHERE id = ? AND status = 'enrolling' FOR UPDATE");
$stmt->execute([$jobId]);
$job = $stmt->fetch();
if (!$job) {
    $pdo->rollBack();
    http_response_code(404);
    echo json_encode(['status' => 'error', 'message' => 'Enrollment request is no longer active.']);
    exit;
}

if ($result === 'failed') {
    $message = trim((string)($_POST['message'] ?? 'Fingerprint enrollment failed on the sensor.'));
    $message = substr($message !== '' ? $message : 'Fingerprint enrollment failed on the sensor.', 0, 255);
    $stmt = $pdo->prepare("UPDATE fingerprint_enrollment_jobs SET status = 'failed', error_message = ? WHERE id = ?");
    $stmt->execute([$message, $jobId]);
    $pdo->commit();
    echo json_encode(['status' => 'ok', 'message' => 'Enrollment failure recorded.']);
    exit;
}

$stmt = $pdo->prepare("SELECT name, status FROM employees WHERE id = ? FOR UPDATE");
$stmt->execute([$job['employee_id']]);
$employee = $stmt->fetch();
if (!$employee || $employee['status'] !== 'active') {
    $pdo->prepare("UPDATE fingerprint_enrollment_jobs SET status = 'failed', error_message = 'Employee is no longer active.' WHERE id = ?")
        ->execute([$jobId]);
    $pdo->commit();
    http_response_code(409);
    echo json_encode(['status' => 'error', 'message' => 'Employee is no longer active.']);
    exit;
}

$stmt = $pdo->prepare("SELECT id FROM employees WHERE fingerprint_id = ? AND id <> ? LIMIT 1");
$stmt->execute([$job['fingerprint_id'], $job['employee_id']]);
if ($stmt->fetch()) {
    $pdo->prepare("UPDATE fingerprint_enrollment_jobs SET status = 'failed', error_message = 'Fingerprint ID is already linked to another employee.' WHERE id = ?")
        ->execute([$jobId]);
    $pdo->commit();
    http_response_code(409);
    echo json_encode(['status' => 'error', 'message' => 'Fingerprint ID is already linked to another employee.']);
    exit;
}

try {
    $stmt = $pdo->prepare("UPDATE employees SET fingerprint_id = ? WHERE id = ?");
    $stmt->execute([$job['fingerprint_id'], $job['employee_id']]);
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? null) !== 1062) {
        $pdo->rollBack();
        throw $e;
    }
    $pdo->prepare("UPDATE fingerprint_enrollment_jobs SET status = 'failed', error_message = 'Fingerprint ID is already linked to another employee.' WHERE id = ?")
        ->execute([$jobId]);
    $pdo->commit();
    http_response_code(409);
    echo json_encode(['status' => 'error', 'message' => 'Fingerprint ID is already linked to another employee.']);
    exit;
}

$stmt = $pdo->prepare("UPDATE fingerprint_enrollment_jobs SET status = 'completed', error_message = NULL WHERE id = ?");
$stmt->execute([$jobId]);
logAction(
    $pdo,
    (int)$job['requested_by'],
    'complete_fingerprint_enrollment',
    "{$employee['name']}: fingerprint ID {$job['fingerprint_id']} linked"
);
$pdo->commit();
echo json_encode([
    'status' => 'ok',
    'employee_name' => $employee['name'],
    'fingerprint_id' => (int)$job['fingerprint_id'],
]);
