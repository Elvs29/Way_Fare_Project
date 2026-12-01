<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';

$user = requireWayfareRole(null, true);
if (!in_array($user['role'], ['passenger', 'admin'], true)) wayfareJsonError(403, 'Profile editing is not available for this account.');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$db = wayfareDatabase();

$name = trim((string) ($_POST['name'] ?? ''));
$emailInput = trim((string) ($_POST['email'] ?? ''));
$email = $emailInput === '' ? null : $emailInput;
$mobile = preg_replace('/[\s()-]/', '', trim((string) ($_POST['mobile'] ?? '')));
$barangay = trim((string) ($_POST['barangay'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));

if (mb_strlen($name) < 2 || mb_strlen($name) > 120) wayfareJsonError(422, 'Enter a name between 2 and 120 characters.');
if ($email !== null && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) wayfareJsonError(422, 'Enter a valid email address.');
if (!preg_match('/^(09\d{9}|\+639\d{9}|639\d{9})$/', (string) $mobile)) wayfareJsonError(422, 'Enter a valid Philippine mobile number, such as 09XXXXXXXXX.');
if (mb_strlen($barangay) > 100 || mb_strlen($address) > 190) wayfareJsonError(422, 'The address is too long.');
if ($barangay !== '') {
    $barangayQuery = $db->prepare('SELECT 1 FROM barangays WHERE name=:name LIMIT 1');
    $barangayQuery->execute(['name' => $barangay]);
    if (!$barangayQuery->fetchColumn()) wayfareJsonError(422, 'Choose a barangay in Panabo City.');
}
$duplicate = $db->prepare('SELECT id FROM users WHERE id<>:id AND (mobile=:mobile OR (:email_check IS NOT NULL AND email=:email_value)) LIMIT 1');
$duplicate->execute(['id' => $user['id'], 'mobile' => $mobile, 'email_check' => $email, 'email_value' => $email]);
if ($duplicate->fetchColumn()) wayfareJsonError(409, 'That email or mobile number is already used by another account.');

$photoExtension = null;
if (isset($_FILES['profile_photo']) && (int) ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $photo = $_FILES['profile_photo'];
    if ((int) $photo['error'] !== UPLOAD_ERR_OK || (int) $photo['size'] > 3 * 1024 * 1024) wayfareJsonError(422, 'Choose an image smaller than 3 MB.');
    $imageInfo = @getimagesize((string) $photo['tmp_name']);
    $mime = $imageInfo['mime'] ?? '';
    $photoExtension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$photoExtension || !$imageInfo || $imageInfo[0] > 6000 || $imageInfo[1] > 6000 || $imageInfo[0] * $imageInfo[1] > 25000000) wayfareJsonError(422, 'Upload a valid JPG, PNG, or WEBP image.');
}

try {
    $update = $db->prepare('UPDATE users SET name=:name,email=:email,mobile=:mobile,barangay=:barangay,address=:address WHERE id=:id AND role=:role');
    $update->execute(['name' => $name, 'email' => $email, 'mobile' => $mobile, 'barangay' => $barangay ?: null, 'address' => $address ?: null, 'id' => $user['id'], 'role' => $user['role']]);
} catch (PDOException $exception) {
    error_log('WayFare profile update failed: ' . $exception->getMessage());
    wayfareJsonError(409, 'The profile could not be saved. Check that the email and mobile are unique.');
}

$photoUrl = null;
if ($photoExtension !== null) {
    $directory = __DIR__ . '/../uploads/profile-photos';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) wayfareJsonError(500, 'Profile saved, but the photo folder could not be created.');
    $filename = 'user-' . (int) $user['id'] . '-' . bin2hex(random_bytes(6)) . '.' . $photoExtension;
    $destination = $directory . '/' . $filename;
    if (!move_uploaded_file((string) $_FILES['profile_photo']['tmp_name'], $destination)) wayfareJsonError(500, 'Profile saved, but the photo could not be stored.');
    foreach (glob($directory . '/user-' . (int) $user['id'] . '-*') ?: [] as $oldPhoto) if ($oldPhoto !== $destination && is_file($oldPhoto)) @unlink($oldPhoto);
    $photoUrl = wayfareBasePath() . '/uploads/profile-photos/' . rawurlencode($filename);
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'message' => 'Profile updated successfully.', 'profile_photo' => $photoUrl, 'user' => ['name' => $name, 'email' => $email, 'mobile' => $mobile, 'barangay' => $barangay, 'address' => $address]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
