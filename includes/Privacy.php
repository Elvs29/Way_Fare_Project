<?php
declare(strict_types=1);

function wayfareMaskedName(?string $name): string
{
    $parts = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    if (!$parts) return 'WayFare user';
    if (count($parts) === 1) return $parts[0] . ' •';
    $last = $parts[count($parts) - 1];
    return $parts[0] . ' ' . mb_strtoupper(mb_substr($last, 0, 1, 'UTF-8'), 'UTF-8') . '.';
}

function wayfareMaskedMobile(?string $mobile): string
{
    $digits = preg_replace('/\D+/', '', (string) $mobile) ?: '';
    if (strlen($digits) < 6) return '••••••••';
    if (str_starts_with($digits, '63')) return '+63' . substr($digits, 2, 3) . '-***-**' . substr($digits, -2);
    return substr($digits, 0, 4) . '-***-**' . substr($digits, -2);
}
