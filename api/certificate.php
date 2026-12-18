<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (file_exists(__DIR__ . '/../config/db.php')) {
    require_once __DIR__ . '/../config/db.php';
} else {
    require_once __DIR__ . '/../db.php';
}

header('Content-Type: application/json; charset=utf-8');

function certJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    certJson(401, ['ok' => false, 'error' => 'Please sign in first.']);
}

$code = trim((string)($_GET['code'] ?? ''));
$regId = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;

if ($code === '' && $regId <= 0) {
    certJson(422, ['ok' => false, 'error' => 'A code or registration_id is required.']);
}

$sql = 'SELECT r.registration_id, r.user_id, r.status, r.attended, r.earned_hours,
               r.certificate_code, r.attended_at,
               u.full_name, u.email,
               cr.role_title,
               c.title AS campaign_title, c.start_date, c.end_date,
               o.org_name
        FROM registrations r
        JOIN users u ON u.user_id = r.user_id
        JOIN campaign_roles cr ON cr.role_id = r.role_id
        JOIN campaigns c ON c.campaign_id = cr.campaign_id
        LEFT JOIN organizations o ON o.org_id = c.org_id
        WHERE ' . ($code !== '' ? 'r.certificate_code = :val' : 'r.registration_id = :val') . '
        LIMIT 1';

$stmt = $pdo->prepare($sql);
$stmt->execute(['val' => $code !== '' ? $code : $regId]);
$cert = $stmt->fetch();

if (!$cert) {
    certJson(404, ['ok' => false, 'error' => 'Certificate not found.']);
}

$isOwner = ((int)$cert['user_id'] === (int)$_SESSION['user_id']);
$isStaff = in_array($_SESSION['role'] ?? '', ['organizer', 'admin'], true);
if (!$isOwner && !$isStaff) {
    certJson(403, ['ok' => false, 'error' => 'You are not allowed to view this certificate.']);
}

if ((int)$cert['attended'] !== 1 || empty($cert['certificate_code'])) {
    certJson(409, ['ok' => false, 'error' => 'Attendance has not been approved yet, so no certificate is issued.']);
}

certJson(200, ['ok' => true, 'certificate' => $cert]);
