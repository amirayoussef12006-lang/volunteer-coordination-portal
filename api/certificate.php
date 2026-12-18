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
    certJson(401, ['ok' => false, 'error' => 'يجب تسجيل الدخول أولاً.']);
}

$code = trim((string)($_GET['code'] ?? ''));
$regId = isset($_GET['registration_id']) ? (int)$_GET['registration_id'] : 0;

if ($code === '' && $regId <= 0) {
    certJson(422, ['ok' => false, 'error' => 'يلزم تمرير code أو registration_id.']);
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
    certJson(404, ['ok' => false, 'error' => 'الشهادة غير موجودة.']);
}

$isOwner = ((int)$cert['user_id'] === (int)$_SESSION['user_id']);
$isStaff = in_array($_SESSION['role'] ?? '', ['organizer', 'admin'], true);
if (!$isOwner && !$isStaff) {
    certJson(403, ['ok' => false, 'error' => 'غير مصرح لك بعرض هذه الشهادة.']);
}

if ((int)$cert['attended'] !== 1 || empty($cert['certificate_code'])) {
    certJson(409, ['ok' => false, 'error' => 'لم يتم اعتماد الحضور وإصدار الشهادة بعد.']);
}

certJson(200, ['ok' => true, 'certificate' => $cert]);
