<?php
require_once __DIR__ . '/includes/auth_bootstrap.php';
requireLogin();

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed.']);
    exit;
}

$throughId = filter_var($_POST['through_id'] ?? null, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1],
]);
if ($throughId === false || $throughId === null) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid notification ID.']);
    exit;
}

if ($_SESSION['role'] === 'admin') {
    $latestStmt = $pdo->query("SELECT MAX(id) FROM audit_logs WHERE action = 'reset_password'");
} elseif ($_SESSION['role'] === 'employee') {
    $latestStmt = $pdo->prepare("SELECT MAX(id) FROM audit_logs WHERE user_id = ? AND action = 'reset_password'");
    $latestStmt->execute([(int)$_SESSION['user_id']]);
} else {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'Forbidden.']);
    exit;
}

$latestId = (int)$latestStmt->fetchColumn();
if ($throughId > $latestId) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Notification does not exist.']);
    exit;
}

logAction($pdo, (int)$_SESSION['user_id'], 'read_password_notifications', 'through_id=' . $throughId);
echo json_encode(['ok' => true]);
