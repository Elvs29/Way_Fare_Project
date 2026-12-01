<?php
declare(strict_types=1);

function wayfareProfilePhotoUrl(int $userId, string $kind = 'user'): ?string
{
    if ($userId < 1 || !in_array($kind, ['user', 'driver'], true)) return null;
    $directory = __DIR__ . '/../uploads/profile-photos';
    $photos = glob($directory . '/' . $kind . '-' . $userId . '-*') ?: [];
    if (!$photos) return null;
    usort($photos, static fn(string $a, string $b): int => filemtime($b) <=> filemtime($a));
    $basePath = wayfareBasePath();
    return $basePath . '/uploads/profile-photos/' . rawurlencode(basename($photos[0]));
}
