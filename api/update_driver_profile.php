<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';

$driver = requireWayfareRole('driver', true);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') wayfareJsonError(405, 'POST is required.');
ensureWayfareCsrf(true);
$db = wayfareDatabase();

$name = trim((string) ($_POST['name'] ?? ''));
$emailInput = trim((string) ($_POST['email'] ?? ''));
$email = $emailInput === '' ? null : $emailInput;
$mobile = preg_replace('/[\s()-]/', '', trim((string) ($_POST['mobile'] ?? '')));
$barangay = trim((string) ($_POST['barangay'] ?? ''));
$address = trim((string) ($_POST['address'] ?? ''));
$bodyNumber = trim((string) ($_POST['body_number'] ?? ''));
$mtopNumber = trim((string) ($_POST['mtop_number'] ?? ''));
$toda = trim((string) ($_POST['toda_affiliation'] ?? ''));
$plate = trim((string) ($_POST['plate_number'] ?? ''));
$license = trim((string) ($_POST['license_number'] ?? ''));

if (mb_strlen($name) < 2 || mb_strlen($name) > 120) wayfareJsonError(422, 'Enter a name between 2 and 120 characters.');
if ($email !== null && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 190)) wayfareJsonError(422, 'Enter a valid email address.');
if (!preg_match('/^(09\d{9}|\+639\d{9}|639\d{9})$/', (string) $mobile)) wayfareJsonError(422, 'Enter a valid Philippine mobile number, such as 09XXXXXXXXX.');
if (mb_strlen($barangay) > 100 || mb_strlen($address) > 190) wayfareJsonError(422, 'The address is too long.');
if ($bodyNumber === '' || mb_strlen($bodyNumber) > 20 || $mtopNumber === '' || mb_strlen($mtopNumber) > 50 || $toda === '' || mb_strlen($toda) > 120 || $plate === '' || mb_strlen($plate) > 20 || $license === '' || mb_strlen($license) > 50) {
    wayfareJsonError(422, 'Complete all tricycle and driver verification details.');
}
if ($barangay !== '') {
    $barangayQuery = $db->prepare('SELECT 1 FROM barangays WHERE name=:name LIMIT 1');
    $barangayQuery->execute(['name' => $barangay]);
    if (!$barangayQuery->fetchColumn()) wayfareJsonError(422, 'Choose a barangay in Panabo City.');
}

$emailCheck = $db->prepare('SELECT id FROM users WHERE id<>:id AND (mobile=:mobile OR (:email_check IS NOT NULL AND email=:email_value)) LIMIT 1');
$emailCheck->execute(['id' => $driver['id'], 'mobile' => $mobile, 'email_check' => $email, 'email_value' => $email]);
if ($emailCheck->fetchColumn()) wayfareJsonError(409, 'That email or mobile number is already used by another account.');

$profileQuery = $db->prepare('SELECT body_number,mtop_number,toda_affiliation,plate_number,license_number,verification_status FROM driver_profiles WHERE user_id=:id');
$profileQuery->execute(['id' => $driver['id']]);
$oldProfile = $profileQuery->fetch();
if (!$oldProfile) wayfareJsonError(409, 'Your driver profile is not available. Contact the WayFare administrator.');
$driverFields = ['body_number' => $bodyNumber, 'mtop_number' => $mtopNumber, 'toda_affiliation' => $toda, 'plate_number' => $plate, 'license_number' => $license];
foreach ($driverFields as $column => $value) {
    $check = $db->prepare("SELECT user_id FROM driver_profiles WHERE {$column}=:value AND user_id<>:id LIMIT 1");
    $check->execute(['value' => $value, 'id' => $driver['id']]);
    if ($check->fetchColumn()) wayfareJsonError(409, "That {$column} is already registered to another driver.");
}
$verificationChanged = false;
foreach ($driverFields as $column => $value) {
    if ((string) $oldProfile[$column] !== $value) $verificationChanged = true;
}

$photoExtension = null;
if (isset($_FILES['profile_photo']) && (int) ($_FILES['profile_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $photo = $_FILES['profile_photo'];
    if ((int) $photo['error'] !== UPLOAD_ERR_OK || (int) $photo['size'] > 3 * 1024 * 1024) wayfareJsonError(422, 'Choose an image smaller than 3 MB.');
    $imageInfo = @getimagesize((string) $photo['tmp_name']);
    $mime = $imageInfo['mime'] ?? '';
    $photoExtension = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime] ?? null;
    if (!$photoExtension || !$imageInfo || $imageInfo[0] > 6000 || $imageInfo[1] > 6000 || $imageInfo[0] * $imageInfo[1] > 25000000) {
        wayfareJsonError(422, 'Upload a valid JPG, PNG, or WEBP image.');
    }
}

$newPhotoPath = null;
try {
    $db->beginTransaction();
    $userUpdate = $db->prepare('UPDATE users SET name=:name,email=:email,mobile=:mobile,barangay=:barangay,address=:address WHERE id=:id AND role=\'driver\'');
    $userUpdate->execute(['name' => $name, 'email' => $email, 'mobile' => $mobile, 'barangay' => $barangay ?: null, 'address' => $address ?: null, 'id' => $driver['id']]);
    if ($verificationChanged) {
        $profileUpdate = $db->prepare("UPDATE driver_profiles SET body_number=:body,mtop_number=:mtop,toda_affiliation=:toda,plate_number=:plate,license_number=:license,verification_status='pending',is_online=0,last_latitude=NULL,last_longitude=NULL,location_updated_at=NULL WHERE user_id=:id");
    } else {
        $profileUpdate = $db->prepare('UPDATE driver_profiles SET body_number=:body,mtop_number=:mtop,toda_affiliation=:toda,plate_number=:plate,license_number=:license WHERE user_id=:id');
    }
    $profileUpdate->execute(['body' => $bodyNumber, 'mtop' => $mtopNumber, 'toda' => $toda, 'plate' => $plate, 'license' => $license, 'id' => $driver['id']]);
    $db->commit();
} catch (PDOException $exception) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('WayFare driver profile update failed: ' . $exception->getMessage());
    wayfareJsonError(409, 'The profile could not be saved. Check that the email, mobile, body, MTOP, plate, and license details are unique.');
} catch (Throwable $exception) {
    if ($db->inTransaction()) $db->rollBack();
    error_log('WayFare driver profile update failed: ' . $exception->getMessage());
    wayfareJsonError(500, 'The profile could not be saved. Please try again.');
}

$photoUrl = null;
if ($photoExtension !== null) {
    $directory = __DIR__ . '/../uploads/profile-photos';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) wayfareJsonError(500, 'Profile saved, but the photo folder could not be created.');
    $newName = 'driver-' . (int) $driver['id'] . '-' . bin2hex(random_bytes(6)) . '.' . $photoExtension;
    $newPhotoPath = $directory . '/' . $newName;
    if (!move_uploaded_file((string) $_FILES['profile_photo']['tmp_name'], $newPhotoPath)) wayfareJsonError(500, 'Profile saved, but the photo could not be stored.');
    foreach (glob($directory . '/driver-' . (int) $driver['id'] . '-*') ?: [] as $oldPhoto) if ($oldPhoto !== $newPhotoPath && is_file($oldPhoto)) @unlink($oldPhoto);
    $photoUrl = wayfareBasePath() . '/uploads/profile-photos/' . rawurlencode($newName);
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'ok' => true,
    'message' => $verificationChanged ? 'Profile saved. Your driver details are pending admin review, and you are offline until verification.' : 'Profile updated successfully.',
    'verification_status' => $verificationChanged ? 'pending' : $oldProfile['verification_status'],
    'is_online' => $verificationChanged ? false : null,
    'profile_photo' => $photoUrl,
    'user' => ['name' => $name, 'email' => $email, 'mobile' => $mobile, 'barangay' => $barangay, 'address' => $address],
    'driver' => $driverFields,
], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
