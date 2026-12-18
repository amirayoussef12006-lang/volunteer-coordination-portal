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
    jsonResponse(401, ['ok' => false, 'error' => 'Please sign in first.']);
}

$userId = (int)$userId;
$role   = (string)$role;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $roleId  = isset($_GET['role_id']) ? (int)$_GET['role_id'] : 0;
    $isStaff = in_array($role, ['organizer', 'admin'], true);

    $cols = 'r.registration_id, r.user_id, r.role_id, r.status, r.attended,
             r.earned_hours, r.certificate_code, r.registered_at, r.attended_at,
             cr.role_title, cr.hours_credit, c.campaign_id, c.title AS campaign_title,
             c.start_date, c.end_date, c.status AS campaign_status';
    $from = 'FROM registrations r
             JOIN campaign_roles cr ON cr.role_id = r.role_id
             JOIN campaigns c ON c.campaign_id = cr.campaign_id
             JOIN organizations o ON o.org_id = c.org_id';

    if ($isStaff) {
        // المنظم يشوف تسجيلات حملات منظمته فقط، والأدمن يشوف الكل
        $where  = [];
        $params = [];
        if ($roleId > 0) { $where[] = 'r.role_id = :role_id'; $params['role_id'] = $roleId; }
        if ($role === 'organizer') { $where[] = 'o.organizer_id = :me'; $params['me'] = $userId; }
        $stmt = $pdo->prepare(
            "SELECT $cols, u.full_name, u.email $from
             JOIN users u ON u.user_id = r.user_id" .
            ($where ? ' WHERE ' . implode(' AND ', $where) : '') .
            ' ORDER BY c.start_date DESC, FIELD(r.status, "confirmed", "waitlist", "cancelled"), r.registered_at ASC'
        );
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare(
            "SELECT $cols $from WHERE r.user_id = :user_id ORDER BY r.registered_at DESC"
        );
        $stmt->execute(['user_id' => $userId]);
    }

    jsonResponse(200, ['ok' => true, 'registrations' => $stmt->fetchAll()]);
}

if ($method !== 'POST') {
    jsonResponse(405, ['ok' => false, 'error' => 'Method not allowed.']);
}

$input   = json_decode(file_get_contents('php://input'), true);
$payload = is_array($input) ? $input : $_POST;
$action  = (string)($payload['action'] ?? 'register');

try {
    if ($action === 'register') {
        $roleId = (int)($payload['role_id'] ?? 0);
        if ($roleId <= 0) {
            jsonResponse(422, ['ok' => false, 'error' => 'Invalid role ID.']);
        }

        $targetUserId = $userId;
        if (isset($payload['user_id']) && in_array($role, ['organizer', 'admin'], true)) {
            $candidateId = (int)$payload['user_id'];
            if ($candidateId > 0) {
                $targetUserId = $candidateId;
            }
        }

        $pdo->beginTransaction();

        $roleStmt = $pdo->prepare(
            'SELECT cr.role_id, cr.capacity, c.status AS campaign_status
             FROM campaign_roles cr
             JOIN campaigns c ON c.campaign_id = cr.campaign_id
             WHERE cr.role_id = :role_id FOR UPDATE'
        );
        $roleStmt->execute(['role_id' => $roleId]);
        $roleRow = $roleStmt->fetch();

        if (!$roleRow) {
            $pdo->rollBack();
            jsonResponse(404, ['ok' => false, 'error' => 'Role not found.']);
        }

        if ($roleRow['campaign_status'] !== 'open') {
            $pdo->rollBack();
            jsonResponse(409, ['ok' => false, 'error' => 'Registration is unavailable: this campaign is not open.']);
        }

        // أي تسجيل سابق لنفس (المتطوع + الدور) — الجدول عليه UNIQUE(user_id, role_id)
        $dupStmt = $pdo->prepare(
            'SELECT registration_id, status FROM registrations
             WHERE user_id = :user_id AND role_id = :role_id LIMIT 1 FOR UPDATE'
        );
        $dupStmt->execute(['user_id' => $targetUserId, 'role_id' => $roleId]);
        $existing = $dupStmt->fetch();
        if ($existing && $existing['status'] !== 'cancelled') {
            $pdo->rollBack();
            jsonResponse(409, ['ok' => false, 'error' => 'You are already registered for this role.']);
        }

        $countStmt = $pdo->prepare(
            'SELECT COUNT(*) FROM registrations WHERE role_id = :role_id AND status = "confirmed"'
        );
        $countStmt->execute(['role_id' => $roleId]);
        $confirmedCount = (int)$countStmt->fetchColumn();

        $capacity       = max(0, (int)($roleRow['capacity'] ?? 0));
        $assignedStatus = ($confirmedCount < $capacity) ? 'confirmed' : 'waitlist';

        if ($existing) {
            // إعادة تفعيل تسجيل ملغى (بدل INSERT اللي كان هيفشل بسبب UNIQUE)
            $reStmt = $pdo->prepare(
                'UPDATE registrations SET status = :status, registered_at = NOW(),
                        attended = 0, earned_hours = 0, attended_at = NULL
                 WHERE registration_id = :id'
            );
            $reStmt->execute(['status' => $assignedStatus, 'id' => (int)$existing['registration_id']]);
            $registrationId = (int)$existing['registration_id'];
        } else {
            $insertStmt = $pdo->prepare(
                'INSERT INTO registrations (user_id, role_id, status) VALUES (:user_id, :role_id, :status)'
            );
            $insertStmt->execute([
                'user_id' => $targetUserId,
                'role_id' => $roleId,
                'status'  => $assignedStatus,
            ]);
            $registrationId = (int)$pdo->lastInsertId();
        }
        $pdo->commit();

        jsonResponse(201, [
            'ok'              => true,
            'registration_id' => $registrationId,
            'status'          => $assignedStatus,
            'message'         => $assignedStatus === 'confirmed'
                ? 'Your spot is confirmed. See you there!'
                : 'This role is full, so you were added to the waitlist. We will confirm you automatically if a spot opens.',
        ]);
    }

    if ($action === 'cancel') {
        $registrationId = (int)($payload['registration_id'] ?? 0);
        if ($registrationId <= 0) {
            jsonResponse(422, ['ok' => false, 'error' => 'Invalid registration ID.']);
        }

        $pdo->beginTransaction();

        $regStmt = $pdo->prepare(
            'SELECT registration_id, user_id, role_id, status, attended
             FROM registrations WHERE registration_id = :id FOR UPDATE'
        );
        $regStmt->execute(['id' => $registrationId]);
        $reg = $regStmt->fetch();

        if (!$reg) {
            $pdo->rollBack();
            jsonResponse(404, ['ok' => false, 'error' => 'Registration not found.']);
        }

        $isOwner = ((int)$reg['user_id'] === $userId);
        $isStaff = in_array($role, ['organizer', 'admin'], true);
        if (!$isOwner && !$isStaff) {
            $pdo->rollBack();
            jsonResponse(403, ['ok' => false, 'error' => 'You are not allowed to cancel this registration.']);
        }

        if ((int)$reg['attended'] === 1) {
            $pdo->rollBack();
            jsonResponse(409, ['ok' => false, 'error' => 'Attendance is already confirmed, so this registration cannot be cancelled.']);
        }

        if ($reg['status'] === 'cancelled') {
            $pdo->rollBack();
            jsonResponse(400, ['ok' => false, 'error' => 'This registration is already cancelled.']);
        }

        $cancelStmt = $pdo->prepare(
            'UPDATE registrations SET status = "cancelled" WHERE registration_id = :id'
        );
        $cancelStmt->execute(['id' => $registrationId]);

        $promotedId = null;
        if ($reg['status'] === 'confirmed') {
            $roleLockStmt = $pdo->prepare(
                'SELECT capacity FROM campaign_roles WHERE role_id = :role_id FOR UPDATE'
            );
            $roleLockStmt->execute(['role_id' => (int)$reg['role_id']]);
            $roleCapacity = max(0, (int)($roleLockStmt->fetchColumn() ?? 0));

            $countStmt = $pdo->prepare(
                'SELECT COUNT(*) FROM registrations WHERE role_id = :role_id AND status = "confirmed"'
            );
            $countStmt->execute(['role_id' => (int)$reg['role_id']]);
            $confirmedCount = (int)$countStmt->fetchColumn();

            if ($confirmedCount < $roleCapacity) {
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
        }

        $pdo->commit();

        jsonResponse(200, [
            'ok'                    => true,
            'status'                => 'cancelled',
            'promoted_registration' => $promotedId,
            'message'               => $promotedId
                ? 'Registration cancelled. The first volunteer on the waitlist was promoted automatically.'
                : 'Registration cancelled successfully.',
        ]);
    }

    jsonResponse(400, ['ok' => false, 'error' => 'Unsupported action.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Registrations API error: ' . $e->getMessage());
    jsonResponse(500, ['ok' => false, 'error' => 'Something went wrong on the server. Please try again.']);
}