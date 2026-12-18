<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';

header('Content-Type: application/json; charset=utf-8');

function out(int $code, array $payload): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$user = currentUser();
if (!$user) {
    out(401, ['ok' => false, 'error' => 'Please sign in first.']);
}
if ($user['role'] !== 'admin') {
    out(403, ['ok' => false, 'error' => 'Admins only.']);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $stats = [
            'users'             => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'pending_orgs'      => (int) $pdo->query("SELECT COUNT(*) FROM organizations WHERE status = 'pending'")->fetchColumn(),
            'campaigns'         => (int) $pdo->query('SELECT COUNT(*) FROM campaigns')->fetchColumn(),
        ];
        $orgs = $pdo->query(
            'SELECT org_id, org_name, city, contact_email, status FROM organizations ORDER BY (status = "pending") DESC, org_id'
        )->fetchAll();
        $campaigns = $pdo->query('SELECT campaign_id, title FROM campaigns ORDER BY campaign_id')->fetchAll();
        out(200, ['ok' => true, 'stats' => $stats, 'orgs' => $orgs, 'campaigns' => $campaigns]);
    }

    if ($method !== 'POST') {
        out(405, ['ok' => false, 'error' => 'Method not allowed.']);
    }

    // JSON فقط (حماية بسيطة من CSRF: الفورم العادي مش هيعدّي)
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === false) {
        out(415, ['ok' => false, 'error' => 'Expected JSON.']);
    }
    $in = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($in)) {
        out(400, ['ok' => false, 'error' => 'Invalid JSON.']);
    }
    $action = $in['action'] ?? '';

    if ($action === 'org_status') {
        $orgId  = (int) ($in['org_id'] ?? 0);
        $status = (string) ($in['status'] ?? '');
        if ($orgId <= 0 || !in_array($status, ['approved', 'rejected'], true)) {
            out(422, ['ok' => false, 'error' => 'Invalid organization or status.']);
        }
        $stmt = $pdo->prepare('UPDATE organizations SET status = ? WHERE org_id = ?');
        $stmt->execute([$status, $orgId]);

        $chk = $pdo->prepare('SELECT COUNT(*) FROM organizations WHERE org_id = ?');
        $chk->execute([$orgId]);
        if ((int) $chk->fetchColumn() === 0) {
            out(404, ['ok' => false, 'error' => 'Organization not found.']);
        }
        out(200, ['ok' => true, 'message' => 'Organization ' . $status . '.']);
    }

    if ($action === 'announce') {
        $title = trim((string) ($in['title'] ?? ''));
        $body  = trim((string) ($in['body'] ?? ''));
        $cid   = isset($in['campaign_id']) && $in['campaign_id'] !== '' ? (int) $in['campaign_id'] : null;
        if ($title === '' || $body === '' || mb_strlen($title) > 180) {
            out(422, ['ok' => false, 'error' => 'Title and message are required.']);
        }
        if ($cid !== null) {
            $c = $pdo->prepare('SELECT COUNT(*) FROM campaigns WHERE campaign_id = ?');
            $c->execute([$cid]);
            if ((int) $c->fetchColumn() === 0) {
                out(422, ['ok' => false, 'error' => 'Campaign not found.']);
            }
        }
        $stmt = $pdo->prepare('INSERT INTO announcements (campaign_id, author_id, title, body) VALUES (?, ?, ?, ?)');
        $stmt->execute([$cid, $user['user_id'], $title, $body]);
        out(200, ['ok' => true, 'message' => 'Announcement published.']);
    }

    out(400, ['ok' => false, 'error' => 'Unknown action.']);
} catch (PDOException $e) {
    error_log('Admin API error: ' . $e->getMessage());
    out(500, ['ok' => false, 'error' => 'Server error.']);
}
