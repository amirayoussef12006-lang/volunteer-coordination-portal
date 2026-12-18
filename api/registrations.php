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

function jsonResponse(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = $_SESSION['user_id'] ?? null;
$role   = $_SESSION['role'] ?? null;

if (!$userId) {
    jsonResponse(401, ['ok' => false, 'error' => 'يجب تسجيل الدخول أولاً.']);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $roleId = isset($_GET['role_id']) ? (int)$_GET['role_id'] : 0;

    if ($roleId > 0 && in_array($role, ['organizer', 'admin'], true)) {
        $stmt = $pdo->prepare(
            'SELECT r.registration_id, r.user_id, r.role_id, r.status, r.attended,
                    r.earned_hours, r.certificate_code, r.registered_at, r.attended_at,
                    u.full_name, u.email, cr.role_title, cr.hours_credit
             FROM registrations r
             JOIN users u ON u.user_id = r.user_id
             JOIN campaign_roles cr ON cr.role_id = r.role_id
             WHERE r.role_id = :role_id
             ORDER BY FIELD(r.status, "confirmed", "waitlist", "cancelled"), r.registered_at ASC'
        );
        $stmt->execute(['role_id' => $roleId]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT r.registration_id, r.user_id, r.role_id, r.status, r.attended,
                    r.earned_hours, r.certificate_code, r.registered_at, r.attended_at,
                    cr.role_title, cr.hours_credit, c.title AS campaign_title
             FROM registrations r
             JOIN campaign_roles cr ON cr.role_id = r.role_id
             JOIN campaigns c ON c.campaign_id = cr.campaign_id
             WHERE r.user_id = :user_id
             ORDER BY r.registered_at DESC'
        );
        $stmt->execute(['user_id' => (int)$userId]);
    }

    jsonResponse(200, ['ok' => true, 'data' => $stmt->fetchAll()]);
}

if ($method !== 'POST') {
    jsonResponse(405, ['ok' => false, 'error' => 'الطريقة غير مسموحة.']);
}

$input  = json_decode(file_get_contents('php://input'), true);
$payload = is_array($input) ? $input : $_POST;
$action = (string)($payload['action'] ?? 'register');

try {
    if ($action === 'register') {
        $roleId = (int)($payload['role_id'] ?? 0);
        $targetUserId = (int)$userId;

        if ($roleId <= 0) {
            jsonResponse(422, ['ok' => false, 'error' => 'معرّف الدور غير صالح.']);
        }

        $pdo->beginTransaction();

        // قفل صف الدور لضمان حساب السعة بدقة عند الطلبات المتزامنة
        $roleStmt = $pdo->prepare('SELECT role_id, capacity FROM campaign_roles WHERE role_id = :role_id FOR UPDATE');
        $roleStmt->execute(['role_id' => $roleId]);
        $roleRow = $roleStmt->fetch();

        if (!$roleRow) {
            $pdo->rollBack();
            jsonResponse(404, ['ok' => false, 'error' => 'الدور غير موجود.']);
        }

        // التحقق من وجود تسجيل سابق نشط
        $dupStmt = $pdo->prepare(
            'SELECT registration_id, status FROM registrations
             WHERE user_id = :user_id AND role_id = :role_id AND status IN ("confirmed", "waitlist")
             LIMIT 1'
        );
        $dupStmt->execute(['user_id' => $targetUserId, 'role_id' => $roleId]);
        if ($dupStmt->fetch()) {
            $pdo->rollBack();
            jsonResponse(409, ['ok' => false, 'error' => 'أنت مسجل بالفعل في هذا الدور.']);
        }

        $countStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM registrations WHERE role_id = :role_id AND status = "confirmed"'
        );
        $countStmt->execute(['role_id' => $roleId]);
        $confirmedCount = (int)$countStmt->fetchColumn();

        $assignedStatus = ($confirmedCount < (int)$roleRow['capacity']) ? 'confirmed' : 'waitlist';

        $insertStmt = $pdo->prepare(
            'INSERT INTO registrations (user_id, role_id, status) VALUES (:user_id, :role_id, :status)'
        );
        $insertStmt->execute([
            'user_id' => $targetUserId,
            'role_id' => $roleId,
            'status'  => $assignedStatus,
        ]);

        $registrationId = (int)$pdo->lastInsertId();
        $pdo->commit();

        jsonResponse(201, [
            'ok'              => true,
            'registration_id' => $registrationId,
            'status'          => $assignedStatus,
            'message'         => $assignedStatus === 'confirmed'
                ? 'تم تأكيد تسجيلك في الدور.'
                : 'اكتمل العدد؛ تم إضافتك إلى قائمة الانتظار (waitlist).',
        ]);
    }

    if ($action === 'cancel') {
        $registrationId = (int)($payload['registration_id'] ?? 0);
        if ($registrationId <= 0) {
            jsonResponse(422, ['ok' => false, 'error' => 'معرّف التسجيل غير صالح.']);
        }

        $pdo->beginTransaction();

        $regStmt = $pdo->prepare(
            'SELECT registration_id, user_id, role_id, status
             FROM registrations WHERE registration_id = :id FOR UPDATE'
        );
        $regStmt->execute(['id' => $registrationId]);
        $reg = $regStmt->fetch();

        if (!$reg) {
            $pdo->rollBack();
            jsonResponse(404, ['ok' => false, 'error' => 'التسجيل غير موجود.']);
        }

        $isOwner = ((int)$reg['user_id'] === (int)$userId);
        $isStaff = in_array($role, ['organizer', 'admin'], true);
        if (!$isOwner && !$isStaff) {
            $pdo->rollBack();
            jsonResponse(403, ['ok' => false, 'error' => 'لا تملك صلاحية إلغاء هذا التسجيل.']);
        }

        if ($reg['status'] === 'cancelled') {
            $pdo->rollBack();
            jsonResponse(400, ['ok' => false, 'error' => 'التسجيل ملغى بالفعل.']);
        }

        $cancelStmt = $pdo->prepare(
            'UPDATE registrations SET status = "cancelled" WHERE registration_id = :id'
        );
        $cancelStmt->execute(['id' => $registrationId]);

        $promotedId = null;
        if ($reg['status'] === 'confirmed') {
            $nextStmt = $pdo->prepare(
                'SELECT registration_id FROM registrations
                 WHERE role_id = :role_id AND status = "waitlist"
                 ORDER BY registered_at ASC, registration_id ASC
                 LIMIT 1 FOR UPDATE'
            );
            $nextStmt->execute(['role_id' => (int)$reg['role_id']]);
            $nextRow = $nextStmt->fetch();

            if ($nextRow) {
                $promotedId = (int)$nextRow['registration_id'];
                $promoteStmt = $pdo->prepare(
                    'UPDATE registrations SET status = "confirmed" WHERE registration_id = :id'
                );
                $promoteStmt->execute(['id' => $promotedId]);
            }
        }

        $pdo->commit();

        jsonResponse(200, [
            'ok'                    => true,
            'status'                => 'cancelled',
            'promoted_registration' => $promotedId,
            'message'               => $promotedId
                ? 'تم الإلغاء وترقية أول متطوع من قائمة الانتظار تلقائياً.'
                : 'تم إلغاء التسجيل بنجاح.',
        ]);
    }

    jsonResponse(400, ['ok' => false, 'error' => 'إجراء غير معروف.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Registrations API error: ' . $e->getMessage());
    jsonResponse(500, ['ok' => false, 'error' => 'حدث خطأ في الخادم أثناء معالجة التسجيل.']);
}