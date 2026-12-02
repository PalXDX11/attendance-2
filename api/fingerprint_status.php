<?php
require '../auth.php';
requireAdmin();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$statusPath = __DIR__ . '/../storage/fingerprint-device-status.json';
$status = null;
if (is_file($statusPath)) {
    $contents = file_get_contents($statusPath);
    if ($contents === false) {
        error_log('Fingerprint device status could not be read.');
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Could not read device status.']);
        exit;
    }
    $status = json_decode($contents, true);
    if (!is_array($status) || !is_int($status['last_seen'] ?? null)
        || !is_bool($status['sensor_ready'] ?? null)) {
        error_log('Fingerprint device status file is invalid.');
        http_response_code(500);
        echo json_encode(['status' => 'error', 'message' => 'Device status data is invalid.']);
        exit;
    }
}

$lastSeen = $status['last_seen'] ?? null;
$online = $lastSeen !== null && time() - $lastSeen <= 30;
echo json_encode([
    'esp32_online' => $online,
    'sensor_ready' => $online && $status['sensor_ready'],
    'last_seen' => $lastSeen === null ? null : date(DATE_ATOM, $lastSeen),
]);
