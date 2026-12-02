<?php
/*
 * Local storage for ID and selfie images. Files stay under storage/verification,
 * which is denied by the storage directory's .htaccess file.
 */

function verificationRoot() {
    return __DIR__ . '/../storage/verification';
}

function philippineIdTypes() {
    return [
        'Philippine National ID (PhilID/ePhilID)',
        "Driver's License",
        'Passport',
        'UMID',
        'SSS ID',
        'GSIS ID',
        'PhilHealth ID',
        'Postal ID',
        'Voter ID',
        'PRC ID',
        'TIN ID',
        'PWD ID',
        'Senior Citizen ID',
    ];
}

function verificationIdTypeKey($idType) {
    $keys = [
        'Philippine National ID (PhilID/ePhilID)' => 'national_id',
        "Driver's License" => 'drivers_license',
        'Passport' => 'passport',
        'UMID' => 'umid',
        'SSS ID' => 'sss',
        'GSIS ID' => 'gsis',
        'PhilHealth ID' => 'philhealth',
        'Postal ID' => 'postal_id',
        'Voter ID' => 'voter_id',
        'PRC ID' => 'prc_id',
        'TIN ID' => 'tin_id',
        'PWD ID' => 'pwd_id',
        'Senior Citizen ID' => 'senior_citizen_id',
    ];
    return is_string($idType) ? ($keys[$idType] ?? null) : null;
}

function normalizeRegistrationIdTypeScan($scan) {
    if (is_string($scan)) {
        if (strlen($scan) > 1024) return null;
        $scan = json_decode($scan, true);
    }
    if (!is_array($scan)) return null;

    $allowed = [
        'national_id', 'drivers_license', 'passport', 'umid', 'sss', 'gsis',
        'philhealth', 'postal_id', 'voter_id', 'prc_id', 'tin_id', 'pwd_id',
        'senior_citizen_id', 'unclear',
    ];
    $normalized = [];
    foreach (['front', 'back'] as $side) {
        $detected = $scan[$side] ?? null;
        $normalized[$side] = is_string($detected) && in_array($detected, $allowed, true)
            ? $detected
            : null;
    }
    return $normalized;
}

function normalizeRegistrationIdProfile($profile) {
    if (is_string($profile)) {
        if (strlen($profile) > 4096) return [];
        $profile = json_decode($profile, true);
    }
    if (!is_array($profile)) return [];

    $limits = [
        'first_name' => 100,
        'middle_name' => 100,
        'last_name' => 100,
        'id_number' => 64,
        'address' => 255,
    ];
    $normalized = [];
    foreach ($limits as $field => $limit) {
        $value = $profile[$field] ?? '';
        if (!is_string($value)) {
            $normalized[$field] = '';
            continue;
        }
        $value = trim(preg_replace('/[\x00-\x1F\x7F]/u', ' ', strip_tags($value)));
        $normalized[$field] = function_exists('mb_substr')
            ? mb_substr($value, 0, $limit)
            : substr($value, 0, $limit);
    }
    return $normalized;
}

function employeeIdProfilePath($employeeId) {
    if (!ctype_digit((string)$employeeId) || (int)$employeeId < 1) {
        throw new InvalidArgumentException('Invalid employee ID details record.');
    }
    return verificationRoot() . '/employees/' . (int)$employeeId . '.json';
}

function readEmployeeIdProfile($employeeId) {
    $path = employeeIdProfilePath($employeeId);
    if (!is_file($path)) return null;
    $contents = file_get_contents($path);
    if ($contents === false) throw new RuntimeException('Could not read private employee ID details.');
    $profile = json_decode($contents, true);
    if (!is_array($profile)) return null;
    $profile['details'] = normalizeRegistrationIdProfile($profile['details'] ?? []);
    return $profile;
}

function saveEmployeeIdProfile($employeeId, $idType, $details) {
    if (!in_array($idType, philippineIdTypes(), true)) {
        throw new InvalidArgumentException('Select a valid Philippine ID type for the employee ID details.');
    }
    $path = employeeIdProfilePath($employeeId);
    ensureVerificationDirectory(dirname($path));
    $metadata = [
        'id_type' => $idType,
        'details' => normalizeRegistrationIdProfile($details),
        'updated_at' => date('Y-m-d H:i:s'),
    ];
    $encoded = json_encode($metadata, JSON_THROW_ON_ERROR);
    if (file_put_contents($path, $encoded, LOCK_EX) !== strlen($encoded)) {
        throw new RuntimeException('Could not save private employee ID details.');
    }
    @chmod($path, 0600);
}

function deleteEmployeeIdProfile($employeeId) {
    $path = employeeIdProfilePath($employeeId);
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Could not remove private employee ID details.');
    }
}

function registrationIdTypeScanSummary($metadata) {
    if (!is_array($metadata)) return null;
    $scan = normalizeRegistrationIdTypeScan($metadata['id_type_scan'] ?? null);
    $selected = verificationIdTypeKey($metadata['id_type'] ?? null);
    if ($scan === null || $selected === null) return null;

    $matches = [];
    $mismatches = [];
    $unclear = [];
    foreach (['front' => 'Front', 'back' => 'Back'] as $side => $label) {
        if ($scan[$side] === $selected) {
            $matches[] = $label;
        } elseif ($scan[$side] === null || $scan[$side] === 'unclear') {
            $unclear[] = $label;
        } else {
            $mismatches[] = $label . ': ' . str_replace('_', ' ', $scan[$side]);
        }
    }

    if (count($matches) === 2) {
        return [
            'status' => 'match',
            'label' => 'OCR suggests a match (front and back)',
            'details' => 'Selected type detected on both sides.',
        ];
    }
    if ($mismatches) {
        return [
            'status' => 'review',
            'label' => 'Possible ID type mismatch — review required',
            'details' => implode('; ', array_merge(
                $matches ? ['Selected type detected on ' . implode(' and ', $matches)] : [],
                $mismatches
            )),
        ];
    }
    if ($matches || $unclear) {
        return [
            'status' => 'unclear',
            'label' => 'Partial or unclear scan — review both photos',
            'details' => implode('; ', array_merge(
                $matches ? ['Selected type detected on ' . implode(' and ', $matches)] : [],
                $unclear ? ['Type unclear on ' . implode(' and ', $unclear)] : []
            )),
        ];
    }
    return [
        'status' => 'unclear',
        'label' => 'ID type not identified — review photos',
        'details' => 'The browser could not read a supported ID-type clue.',
    ];
}

function ensureVerificationDirectory($directory) {
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the private verification storage directory.');
    }
}

function decodeVerificationImage($dataUrl) {
    if (!is_string($dataUrl) || !preg_match('#^data:image/(jpeg|png);base64,#', $dataUrl, $matches)) {
        throw new InvalidArgumentException('Capture a JPEG or PNG image before continuing.');
    }

    $encoded = substr($dataUrl, strpos($dataUrl, ',') + 1);
    if (strlen($encoded) > 7 * 1024 * 1024) {
        throw new InvalidArgumentException('The image is too large. Please capture it again.');
    }

    $contents = base64_decode($encoded, true);
    if ($contents === false || strlen($contents) > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('The image is too large or invalid. Please capture it again.');
    }

    $image = @getimagesizefromstring($contents);
    $mime = $matches[1] === 'jpeg' ? 'image/jpeg' : 'image/png';
    if (!$image || $image['mime'] !== $mime || $image[0] > 6000 || $image[1] > 6000) {
        throw new InvalidArgumentException('The image could not be read. Please use a clear JPEG or PNG photo.');
    }

    return ['contents' => $contents, 'mime' => $mime];
}

function saveVerificationImage($dataUrl, $directory) {
    $decoded = decodeVerificationImage($dataUrl);
    ensureVerificationDirectory($directory);
    $filename = bin2hex(random_bytes(24)) . ($decoded['mime'] === 'image/jpeg' ? '.jpg' : '.png');
    $path = $directory . '/' . $filename;
    $written = file_put_contents($path, $decoded['contents'], LOCK_EX);
    if ($written !== strlen($decoded['contents'])) {
        if (is_file($path)) unlink($path);
        throw new RuntimeException('Could not save the image to private local storage.');
    }
    @chmod($path, 0600);
    return ['filename' => $filename, 'mime' => $decoded['mime']];
}

function verificationMetadataPath($kind, $id) {
    if (!in_array($kind, ['registrations', 'logins'], true) || !preg_match('/^[a-zA-Z0-9_-]{1,80}$/', (string)$id)) {
        throw new InvalidArgumentException('Invalid verification record.');
    }
    return verificationRoot() . '/' . $kind . '/' . $id . '.json';
}

function readVerificationMetadata($kind, $id) {
    $path = verificationMetadataPath($kind, $id);
    if (!is_file($path)) return null;
    $contents = file_get_contents($path);
    if ($contents === false) throw new RuntimeException('Could not read private verification metadata.');
    $metadata = json_decode($contents, true);
    return is_array($metadata) ? $metadata : null;
}

function saveRegistrationVerification($registrationId, $idType, $idFrontData, $idBackData, $faceData, $faceDescriptor, $idTypeScan = null, $idProfile = null) {
    $directory = verificationRoot() . '/registrations';
    $saved = [];
    try {
        $saved['id_front'] = saveVerificationImage($idFrontData, $directory);
        $saved['id_back'] = saveVerificationImage($idBackData, $directory);
        $saved['face'] = saveVerificationImage($faceData, $directory);
        $metadata = [
            'id_type' => $idType,
            'id_front_image' => $saved['id_front']['filename'],
            'id_front_mime' => $saved['id_front']['mime'],
            'id_back_image' => $saved['id_back']['filename'],
            'id_back_mime' => $saved['id_back']['mime'],
            'face_image' => $saved['face']['filename'],
            'face_mime' => $saved['face']['mime'],
            'face_descriptor' => normalizeFaceDescriptor($faceDescriptor),
            'submitted_at' => date('Y-m-d H:i:s'),
        ];
        $normalizedIdTypeScan = normalizeRegistrationIdTypeScan($idTypeScan);
        if ($normalizedIdTypeScan !== null) {
            $metadata['id_type_scan'] = $normalizedIdTypeScan;
        }
        $metadata['id_profile'] = normalizeRegistrationIdProfile($idProfile);
        $path = verificationMetadataPath('registrations', $registrationId);
        $encoded = json_encode($metadata, JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $encoded, LOCK_EX) !== strlen($encoded)) {
            if (is_file($path)) unlink($path);
            throw new RuntimeException('Could not save verification metadata.');
        }
        @chmod($path, 0600);
    } catch (Throwable $error) {
        foreach ($saved as $image) {
            $path = $directory . '/' . $image['filename'];
            if (is_file($path)) unlink($path);
        }
        throw $error;
    }
}

function normalizeFaceDescriptor($value) {
    if (is_string($value)) {
        if (strlen($value) > 8192) {
            throw new InvalidArgumentException('The face scan is invalid. Please capture it again.');
        }
        $value = json_decode($value, true);
    }
    if (!is_array($value) || count($value) !== 128 || array_keys($value) !== range(0, 127)) {
        throw new InvalidArgumentException('We could not read the face scan. Start the webcam verification again.');
    }
    $descriptor = [];
    foreach ($value as $number) {
        if ((!is_float($number) && !is_int($number)) || !is_finite((float)$number) || abs((float)$number) > 2) {
            throw new InvalidArgumentException('The face scan is invalid. Please capture it again.');
        }
        $descriptor[] = (float)$number;
    }
    return $descriptor;
}

function userFaceTemplatePath($userId) {
    if (!ctype_digit((string)$userId) || (int)$userId < 1) {
        throw new InvalidArgumentException('Invalid face enrollment account.');
    }
    return verificationRoot() . '/faces/' . (int)$userId . '.json';
}

function employeeFaceTemplatePath($employeeId) {
    if (!ctype_digit((string)$employeeId) || (int)$employeeId < 1) {
        throw new InvalidArgumentException('Invalid employee face enrollment.');
    }
    return verificationRoot() . '/employee_faces/' . (int)$employeeId . '.json';
}

function writeFaceTemplate($path, $descriptor) {
    $metadata = [
        'descriptor' => normalizeFaceDescriptor($descriptor),
        'updated_at' => date('Y-m-d H:i:s'),
    ];
    $encoded = json_encode($metadata, JSON_THROW_ON_ERROR);
    $directory = dirname($path);
    ensureVerificationDirectory($directory);
    if (is_file($path)) {
        throw new RuntimeException('A face enrollment already exists for this account.');
    }
    $temporaryPath = tempnam($directory, '.face-');
    if ($temporaryPath === false) {
        throw new RuntimeException('Could not prepare the private face enrollment.');
    }
    try {
        if (file_put_contents($temporaryPath, $encoded, LOCK_EX) !== strlen($encoded)) {
            throw new RuntimeException('Could not save the private face enrollment.');
        }
        @chmod($temporaryPath, 0600);
        if (!rename($temporaryPath, $path)) {
            throw new RuntimeException('Could not finalize the private face enrollment.');
        }
    } finally {
        if (is_file($temporaryPath)) unlink($temporaryPath);
    }
    @chmod($path, 0600);
}

function saveUserFaceTemplate($userId, $descriptor) {
    writeFaceTemplate(userFaceTemplatePath($userId), $descriptor);
}

function userFaceTemplateFromMetadata($data) {
    if (!is_array($data)) {
        throw new RuntimeException('The private face enrollment is invalid.');
    }

    // Older files store one descriptor; tolerate files created by the temporary multi-face flow
    // by continuing to use only their primary descriptor.
    $descriptor = $data['descriptor'] ?? ($data['descriptors'][0] ?? null);
    if ($descriptor === null) {
        throw new RuntimeException('The private face enrollment is invalid.');
    }
    try {
        return normalizeFaceDescriptor($descriptor);
    } catch (InvalidArgumentException $error) {
        throw new RuntimeException('The private face enrollment is invalid.', 0, $error);
    }
}

function readUserFaceTemplate($userId) {
    $path = userFaceTemplatePath($userId);
    if (!is_file($path)) return null;
    $contents = file_get_contents($path);
    if ($contents === false) throw new RuntimeException('Could not read the private face enrollment.');
    $data = json_decode($contents, true);
    if (!is_array($data)) throw new RuntimeException('The private face enrollment is invalid.');
    return userFaceTemplateFromMetadata($data);
}

function readEmployeeFaceTemplate($employeeId) {
    $path = employeeFaceTemplatePath($employeeId);
    if (!is_file($path)) return null;
    $contents = file_get_contents($path);
    if ($contents === false) throw new RuntimeException('Could not read the private employee face enrollment.');
    $data = json_decode($contents, true);
    if (!is_array($data)) throw new RuntimeException('The private employee face enrollment is invalid.');
    return userFaceTemplateFromMetadata($data);
}

function saveEmployeeFaceTemplate($employeeId, $descriptor) {
    writeFaceTemplate(employeeFaceTemplatePath($employeeId), $descriptor);
}

function deleteEmployeeFaceTemplate($employeeId) {
    $path = employeeFaceTemplatePath($employeeId);
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Could not remove the private employee face enrollment.');
    }
}

function assertFaceDescriptorUnique($pdo, $userId, $candidate, $employeeId = null, $accountRole = 'employee') {
    $candidate = normalizeFaceDescriptor($candidate);

    // Face uniqueness is enforced between employee accounts, but admin faces
    // may be reused while testing or managing employee accounts.
    if ($accountRole !== 'employee') {
        return;
    }

    $userQuery = $userId === null
        ? $pdo->query("SELECT id FROM users WHERE role = 'employee' ORDER BY id")
        : $pdo->prepare("SELECT id FROM users WHERE role = 'employee' AND id <> ? ORDER BY id");
    if ($userId !== null) $userQuery->execute([(int)$userId]);

    foreach ($userQuery->fetchAll(PDO::FETCH_COLUMN) as $otherUserId) {
        $enrolled = readUserFaceTemplate((int)$otherUserId);
        if ($enrolled !== null && compareFaceDescriptors($enrolled, $candidate)) {
            throw new InvalidArgumentException('This face is already enrolled to another account. Use the face belonging to the person being added.');
        }
    }

    $employeeQuery = $employeeId === null
        ? $pdo->query("SELECT id FROM employees ORDER BY id")
        : $pdo->prepare("SELECT id FROM employees WHERE id <> ? ORDER BY id");
    if ($employeeId !== null) $employeeQuery->execute([(int)$employeeId]);

    foreach ($employeeQuery->fetchAll(PDO::FETCH_COLUMN) as $otherEmployeeId) {
        $enrolled = readEmployeeFaceTemplate((int)$otherEmployeeId);
        if ($enrolled !== null && compareFaceDescriptors($enrolled, $candidate)) {
            throw new InvalidArgumentException('This face is already enrolled to another account. Use the face belonging to the person being added.');
        }
    }
}

function saveUserFaceTemplateFromRegistration($registrationId, $userId, $employeeId = null, $pdo = null, $allowDuplicateFace = false) {
    $metadata = readVerificationMetadata('registrations', $registrationId);
    if (!$metadata || !isset($metadata['face_descriptor'])) {
        throw new RuntimeException('The registration face enrollment is missing.');
    }
    $registrationDescriptor = normalizeFaceDescriptor($metadata['face_descriptor']);
    $employeeDescriptor = $employeeId === null ? null : readEmployeeFaceTemplate($employeeId);
    if ($employeeDescriptor !== null) {
        if (!compareFaceDescriptors($employeeDescriptor, $registrationDescriptor)) {
            throw new InvalidArgumentException('The registration face does not match the face enrolled when this employee was added. Do not approve this account until the identity is checked.');
        }
        if ($pdo !== null && !$allowDuplicateFace) {
            assertFaceDescriptorUnique($pdo, $userId, $employeeDescriptor, $employeeId);
        }
        saveUserFaceTemplate($userId, $employeeDescriptor);
    } else {
        if ($pdo !== null && !$allowDuplicateFace) {
            assertFaceDescriptorUnique($pdo, $userId, $registrationDescriptor, $employeeId);
        }
        saveUserFaceTemplate($userId, $registrationDescriptor);
    }
    return true;
}

function deleteUserFaceTemplate($userId) {
    $path = userFaceTemplatePath($userId);
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Could not remove the private face enrollment.');
    }
}

function compareFaceDescriptors($enrolled, $candidate, $threshold = 0.6) {
    $enrolled = normalizeFaceDescriptor($enrolled);
    $candidate = normalizeFaceDescriptor($candidate);
    $sum = 0.0;
    foreach ($enrolled as $index => $value) {
        $difference = $value - $candidate[$index];
        $sum += $difference * $difference;
    }
    return sqrt($sum) <= $threshold;
}

function saveLoginSelfie($userId, $username, $idType, $idData, $faceData) {
    $directory = verificationRoot() . '/logins';
    $id = bin2hex(random_bytes(16));
    $saved = [];
    try {
        $saved['face'] = saveVerificationImage($faceData, $directory);
        $metadata = [
            'user_id' => (int)$userId,
            'username' => $username,
            'image' => $saved['face']['filename'],
            'mime' => $saved['face']['mime'],
            'captured_at' => date('Y-m-d H:i:s'),
        ];
        if ($idData !== '') {
            if (!in_array($idType, philippineIdTypes(), true)) {
                throw new InvalidArgumentException('Select a valid Philippine ID type.');
            }
            $saved['id'] = saveVerificationImage($idData, $directory);
            $metadata['id_type'] = $idType;
            $metadata['id_image'] = $saved['id']['filename'];
            $metadata['id_mime'] = $saved['id']['mime'];
        }
        $path = verificationMetadataPath('logins', $id);
        $encoded = json_encode($metadata, JSON_THROW_ON_ERROR);
        if (file_put_contents($path, $encoded, LOCK_EX) !== strlen($encoded)) {
            if (is_file($path)) unlink($path);
            throw new RuntimeException('Could not save login verification metadata.');
        }
        @chmod($path, 0600);
    } catch (Throwable $error) {
        foreach ($saved as $image) {
            $imagePath = $directory . '/' . $image['filename'];
            if (is_file($imagePath)) unlink($imagePath);
        }
        throw $error;
    }
    return $id;
}

function deleteLoginSelfie($id) {
    if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/', $id)) {
        throw new InvalidArgumentException('Invalid sign-in record.');
    }

    $metadata = readVerificationMetadata('logins', $id);
    if (!$metadata) return null;

    $directory = verificationRoot() . '/logins';
    foreach (['image', 'id_image'] as $key) {
        $filename = $metadata[$key] ?? '';
        if (is_string($filename) && preg_match('/^[a-f0-9]{48}\.(jpg|png)$/', $filename)) {
            $path = $directory . '/' . $filename;
            if (is_file($path) && !unlink($path)) {
                throw new RuntimeException('Could not delete the sign-in image.');
            }
        }
    }

    $path = verificationMetadataPath('logins', $id);
    if (is_file($path) && !unlink($path)) {
        throw new RuntimeException('Could not delete the sign-in record.');
    }
    return $metadata;
}

function deleteLoginSelfiesForUser($userId) {
    $directory = verificationRoot() . '/logins';
    if (!is_dir($directory)) return;

    foreach (glob($directory . '/*.json') ?: [] as $metadataPath) {
        $id = basename($metadataPath, '.json');
        if (!preg_match('/^[a-f0-9]{32}$/', $id)) continue;
        $metadata = readVerificationMetadata('logins', $id);
        if (is_array($metadata) && (int)($metadata['user_id'] ?? 0) === (int)$userId) {
            deleteLoginSelfie($id);
        }
    }
}

function deleteRegistrationVerification($registrationId) {
    $metadata = readVerificationMetadata('registrations', $registrationId);
    if (!$metadata) return;

    $directory = verificationRoot() . '/registrations';
    foreach (['id_front_image', 'id_back_image', 'id_image', 'face_image'] as $key) {
        $filename = $metadata[$key] ?? '';
        if (is_string($filename) && preg_match('/^[a-f0-9]{48}\.(jpg|png)$/', $filename)) {
            $path = $directory . '/' . $filename;
            if (is_file($path)) unlink($path);
        }
    }
    $path = verificationMetadataPath('registrations', $registrationId);
    if (is_file($path)) unlink($path);
}

function cleanupExpiredRegistrations($pdo) {
    $expiresBefore = date('Y-m-d H:i:s', time() - 86400);
    $stmt = $pdo->prepare("SELECT id FROM registrations WHERE status = 'unverified' AND created_at < ?");
    $stmt->execute([$expiresBefore]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $registrationId) {
        deleteRegistrationVerification((int)$registrationId);
    }
    $pdo->prepare("DELETE FROM registrations WHERE status = 'unverified' AND created_at < ?")
        ->execute([$expiresBefore]);
}

function cleanupOldLoginSelfies($maxAgeDays = 30) {
    $directory = verificationRoot() . '/logins';
    if (!is_dir($directory)) return;

    foreach (glob($directory . '/*.json') ?: [] as $metadataPath) {
        $contents = file_get_contents($metadataPath);
        $metadata = $contents === false ? null : json_decode($contents, true);
        $capturedAt = is_array($metadata) ? strtotime($metadata['captured_at'] ?? '') : false;
        if ($capturedAt !== false && $capturedAt >= time() - $maxAgeDays * 86400) continue;

        if (is_array($metadata)) {
            foreach (['image', 'id_image'] as $key) {
                if (is_string($metadata[$key] ?? null)
                    && preg_match('/^[a-f0-9]{48}\.(jpg|png)$/', $metadata[$key])) {
                    $imagePath = $directory . '/' . $metadata[$key];
                    if (is_file($imagePath)) unlink($imagePath);
                }
            }
        }
        if (is_file($metadataPath)) unlink($metadataPath);
    }
}
