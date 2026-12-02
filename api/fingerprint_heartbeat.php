<?php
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
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$sensorReady = $_POST['sensor_ready'] ?? null;
if (!in_array($sensorReady, ['0', '1', 0, 1], true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'message' => 'Invalid sensor status.']);
    exit;
}

$statusPath = __DIR__ . '/../storage/fingerprint-device-status.json';
$status = [
    'last_seen' => time(),
    'sensor_ready' => (int)$sensorReady === 1,
];
$encoded = json_encode($status, JSON_THROW_ON_ERROR);
$written = file_put_contents($statusPath, $encoded, LOCK_EX);
if ($written !== strlen($encoded)) {
    error_log('Fingerprint device heartbeat could not be saved.');
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Could not save device status.']);
    exit;
}
@chmod($statusPath, 0600);

echo json_encode(['status' => 'ok']);
