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

function attendanceJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$role = $_SESSION['role'] ?? null;
if (!isset($_SESSION['user_id']) || !in_array($role, ['organizer', 'admin'], true)) {
    attendanceJson(403, ['ok' => false, 'error' => 'غير مصرح لك بتأكيد الحضور.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    attendanceJson(405, ['ok' => false, 'error' => 'الطريقة غير مسموحة.']);
}

$raw = json_decode(file_get_contents('php://input'), true);
$input = is_array($raw) ? $raw : $_POST;
$registrationId = (int)($input['registration_id'] ?? 0);

if ($registrationId <= 0) {
    attendanceJson(422, ['ok' => false, 'error' => 'معرّف التسجيل غير صالح.']);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT r.registration_id, r.status, r.attended, r.certificate_code, cr.hours_credit
         FROM registrations r
         JOIN campaign_roles cr ON cr.role_id = r.role_id
         WHERE r.registration_id = :id FOR UPDATE'
    );
    $stmt->execute(['id' => $registrationId]);
    $row = $stmt->fetch();

    if (!$row) {
        $pdo->rollBack();
        attendanceJson(404, ['ok' => false, 'error' => 'التسجيل غير موجود.']);
    }

    if ($row['status'] !== 'confirmed') {
        $pdo->rollBack();
        attendanceJson(409, ['ok' => false, 'error' => 'لا يمكن تأكيد حضور تسجيل غير مؤكد.']);
    }

    $certCode = $row['certificate_code'] ?: ('CERT-' . strtoupper(bin2hex(random_bytes(5))));

    $update = $pdo->prepare(
        'UPDATE registrations
         SET attended = 1,
             attended_at = COALESCE(attended_at, NOW()),
             earned_hours = :hours,
             certificate_code = :cert_code
         WHERE registration_id = :id'
    );
    $update->execute([
        'hours'     => $row['hours_credit'],
        'cert_code' => $certCode,
        'id'        => $registrationId,
    ]);

    $pdo->commit();

    attendanceJson(200, [
        'ok'               => true,
        'registration_id'  => $registrationId,
        'attended'         => 1,
        'earned_hours'     => (float)$row['hours_credit'],
        'certificate_code' => $certCode,
        'message'          => 'تم تأكيد الحضور واحتساب الساعات وتوليد كود الشهادة.',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Attendance API error: ' . $e->getMessage());
    attendanceJson(500, ['ok' => false, 'error' => 'حدث خطأ أثناء تأكيد الحضور.']);
}
