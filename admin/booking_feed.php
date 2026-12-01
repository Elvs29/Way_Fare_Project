<?php
require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/AdminController.php';
requireWayfareRole('admin', true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'GET is required.');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
$controller = new AdminController(wayfareDatabase());
echo json_encode(['ok' => true, 'bookings' => $controller->rideBookings(), 'updated_at' => (new DateTimeImmutable())->format(DATE_ATOM)], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
