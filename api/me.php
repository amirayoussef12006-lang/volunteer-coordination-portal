<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';

header('Content-Type: application/json; charset=utf-8');

$user = currentUser();
if (!$user) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Not signed in.']);
    exit;
}

echo json_encode(['ok' => true, 'user' => $user, 'home' => dashboardFor($user['role'])], JSON_UNESCAPED_UNICODE);
