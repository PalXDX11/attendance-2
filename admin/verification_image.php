<?php
require_once __DIR__ . '/../includes/auth_bootstrap.php';
require_once '../includes/verification.php';
requireAdmin();

function verificationImageNotFound() {
    http_response_code(404);
    exit('Verification image not found.');
}

$kind = $_GET['kind'] ?? '';
$id = $_GET['id'] ?? '';
$type = $_GET['type'] ?? '';

if (!is_string($kind) || !is_string($id) || !is_string($type)) verificationImageNotFound();

if ($kind === 'registration' && ctype_digit($id) && in_array($type, ['id', 'front', 'back', 'face'], true)) {
    $stmt = $pdo->prepare("SELECT id FROM registrations WHERE id = ? AND status = 'pending'");
    $stmt->execute([(int)$id]);
    if (!$stmt->fetch()) verificationImageNotFound();

    $metadata = readVerificationMetadata('registrations', $id);
    if ($type === 'face') {
        $filenameKey = 'face_image';
        $mimeKey = 'face_mime';
    } elseif ($type === 'back') {
        $filenameKey = 'id_back_image';
        $mimeKey = 'id_back_mime';
    } else {
        $filenameKey = isset($metadata['id_front_image']) ? 'id_front_image' : 'id_image';
        $mimeKey = isset($metadata['id_front_mime']) ? 'id_front_mime' : 'id_mime';
    }
    $directory = verificationRoot() . '/registrations';
} elseif ($kind === 'login' && preg_match('/^[a-f0-9]{32}$/', $id) && in_array($type, ['id', 'face'], true)) {
    $metadata = readVerificationMetadata('logins', $id);
    $filenameKey = $type === 'id' ? 'id_image' : 'image';
    $mimeKey = $type === 'id' ? 'id_mime' : 'mime';
    $directory = verificationRoot() . '/logins';
} else {
    verificationImageNotFound();
}

$filename = is_array($metadata) ? ($metadata[$filenameKey] ?? '') : '';
$mime = is_array($metadata) ? ($metadata[$mimeKey] ?? '') : '';
if (!is_string($filename) || !preg_match('/^[a-f0-9]{48}\.(jpg|png)$/', $filename)
    || !in_array($mime, ['image/jpeg', 'image/png'], true)) {
    verificationImageNotFound();
}

$path = $directory . '/' . $filename;
if (!is_file($path) || !is_readable($path)) verificationImageNotFound();
$image = file_get_contents($path);
if ($image === false) {
    http_response_code(500);
    exit('Could not read the verification image.');
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($image));
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
echo $image;
