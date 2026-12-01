<?php
require_once __DIR__ . '/includes/guard.php';
$user = requireWayfareRole();
header('Location: ' . wayfareRolePath($user['role']));
exit;
