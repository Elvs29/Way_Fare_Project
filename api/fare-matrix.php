<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/guard.php';
require_once __DIR__ . '/../includes/FareCalculator.php';

requireWayfareRole(null, true);
if ($_SERVER['REQUEST_METHOD'] !== 'GET') wayfareJsonError(405, 'GET is required.');

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
$matrix = FareCalculator::activeMatrix(wayfareDatabase());
echo json_encode(['ok' => true, 'matrix' => $matrix], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
