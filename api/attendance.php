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
    attendanceJson(403, ['ok' => false, 'error' => 'You are not allowed to confirm attendance.']);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    attendanceJson(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

$raw = json_decode(file_get_contents('php://input'), true);
$input = is_array($raw) ? $raw : $_POST;
$registrationId = (int)($input['registration_id'] ?? 0);

if ($registrationId <= 0) {
    attendanceJson(422, ['ok' => false, 'error' => 'Invalid registration ID.']);
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare(
        'SELECT r.registration_id, r.user_id, r.status, r.attended, r.certificate_code,
                cr.hours_credit, o.organizer_id
         FROM registrations r
         JOIN campaign_roles cr ON cr.role_id = r.role_id
         JOIN campaigns c ON c.campaign_id = cr.campaign_id
         JOIN organizations o ON o.org_id = c.org_id
         WHERE r.registration_id = :id FOR UPDATE'
    );
    $stmt->execute(['id' => $registrationId]);
    $row = $stmt->fetch();

    if (!$row) {
        $pdo->rollBack();
        attendanceJson(404, ['ok' => false, 'error' => 'Registration not found.']);
    }

    // المنظم يؤكد حضور متطوعي حملات منظمته فقط (الأدمن مستثنى)
    if ($role === 'organizer' && (int)$row['organizer_id'] !== (int)$_SESSION['user_id']) {
        $pdo->rollBack();
        attendanceJson(403, ['ok' => false, 'error' => 'This registration does not belong to your organization.']);
    }

    if ($row['status'] !== 'confirmed') {
        $pdo->rollBack();
        attendanceJson(409, ['ok' => false, 'error' => 'Attendance can only be confirmed for confirmed registrations.']);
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

    // إجمالي ساعات المتطوع = مجموع ساعاته المعتمدة (يتحسب من جديد فمفيش تكرار لو اتضغط مرتين)
    $total = $pdo->prepare(
        'UPDATE users SET total_hours = (SELECT COALESCE(SUM(earned_hours), 0) FROM registrations
                                         WHERE user_id = :uid AND attended = 1)
         WHERE user_id = :uid2'
    );
    $total->execute(['uid' => (int)$row['user_id'], 'uid2' => (int)$row['user_id']]);

    $pdo->commit();

    attendanceJson(200, [
        'ok'               => true,
        'registration_id'  => $registrationId,
        'attended'         => 1,
        'earned_hours'     => (float)$row['hours_credit'],
        'certificate_code' => $certCode,
        'message'          => 'Attendance confirmed, hours credited, and certificate code issued.',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Attendance API error: ' . $e->getMessage());
    attendanceJson(500, ['ok' => false, 'error' => 'Something went wrong while confirming attendance.']);
}
