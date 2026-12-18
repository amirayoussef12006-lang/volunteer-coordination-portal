<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';

header('Content-Type: application/json; charset=utf-8');

function orgOut(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = currentUser();
if (!$user) {
    orgOut(401, ['ok' => false, 'error' => 'Please sign in first.']);
}
if (!in_array($user['role'], ['organizer', 'admin'], true)) {
    orgOut(403, ['ok' => false, 'error' => 'Organizers only.']);
}

try {
    $isAdmin = $user['role'] === 'admin';

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if ($isAdmin) {
            orgOut(403, ['ok' => false, 'error' => 'Only organizers can apply for an organization.']);
        }
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
            orgOut(415, ['ok' => false, 'error' => 'Expected JSON.']);
        }
        $in = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($in) || ($in['action'] ?? '') !== 'create_org') {
            orgOut(400, ['ok' => false, 'error' => 'Unknown action.']);
        }
        $name  = trim((string) ($in['org_name'] ?? ''));
        $city  = trim((string) ($in['city'] ?? ''));
        $email = strtolower(trim((string) ($in['contact_email'] ?? '')));
        $desc  = trim((string) ($in['description'] ?? ''));
        if ($name === '' || mb_strlen($name) > 150) {
            orgOut(422, ['ok' => false, 'error' => 'Organization name is required (max 150 characters).']);
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 150) {
            orgOut(422, ['ok' => false, 'error' => 'A valid contact email is required.']);
        }
        if (mb_strlen($city) > 100) {
            orgOut(422, ['ok' => false, 'error' => 'City is too long.']);
        }
        $stmt = $pdo->prepare(
            "INSERT INTO organizations (organizer_id, org_name, description, city, contact_email, status)
             VALUES (?, ?, ?, ?, ?, 'pending')"
        );
        $stmt->execute([$user['user_id'], $name, $desc, $city, $email]);
        orgOut(200, ['ok' => true, 'message' => 'Application submitted. An admin must approve it before you can create campaigns.']);
    }

    $sql = 'SELECT org_id, org_name, status FROM organizations' . ($isAdmin ? '' : ' WHERE organizer_id = ?') . ' ORDER BY org_id';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($isAdmin ? [] : [$user['user_id']]);
    $orgs = $stmt->fetchAll();

    $sql = 'SELECT c.campaign_id, c.org_id, c.title, c.location, c.start_date, c.status,
                   (SELECT COUNT(*) FROM campaign_roles r WHERE r.campaign_id = c.campaign_id) AS roles_count
            FROM campaigns c
            JOIN organizations o ON o.org_id = c.org_id'
         . ($isAdmin ? '' : ' WHERE o.organizer_id = ?') . ' ORDER BY c.start_date DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($isAdmin ? [] : [$user['user_id']]);
    $campaigns = $stmt->fetchAll();

    orgOut(200, ['ok' => true, 'orgs' => $orgs, 'campaigns' => $campaigns]);
} catch (PDOException $e) {
    error_log('Organizer API error: ' . $e->getMessage());
    orgOut(500, ['ok' => false, 'error' => 'Server error.']);
}
