<?php
declare(strict_types=1);

require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../controllers/CampaignController.php';

header('Content-Type: application/json; charset=utf-8');

$controller = new CampaignController($pdo);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$action = $_GET['action'] ?? $_POST['action'] ?? 'list';

$rawBody = file_get_contents('php://input');
$jsonInput = json_decode($rawBody ?: '', true);
$input = is_array($jsonInput) && !empty($jsonInput) ? $jsonInput : $_POST;

try {
    if ($method === 'GET') {
        if ($action === 'show') {
            $id = (int) ($_GET['id'] ?? 0);
            $campaign = $controller->show($id);
            if (!$campaign) {
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Campaign not found']);
                exit;
            }
            echo json_encode(['ok' => true, 'data' => $campaign]);
            exit;
        }

        $filters = [
            'q'      => $_GET['q'] ?? '',
            'status' => $_GET['status'] ?? '',
            'city'   => $_GET['city'] ?? '',
            'org_id' => $_GET['org_id'] ?? '',
        ];
        echo json_encode(['ok' => true, 'data' => $controller->index($filters)]);
        exit;
    }

    if ($method === 'POST') {
        requireRole('organizer', 'admin');
        $user = currentUser();

        switch ($action) {
            case 'create':
                $res = $controller->create($input, $user);
                break;
            case 'update':
                $id = (int) ($input['campaign_id'] ?? $_GET['id'] ?? 0);
                $res = $controller->update($id, $input, $user);
                break;
            case 'delete':
                $id = (int) ($input['campaign_id'] ?? $_GET['id'] ?? 0);
                $res = $controller->delete($id, $user);
                break;
            case 'add_role':
                $campaignId = (int) ($input['campaign_id'] ?? 0);
                $res = $controller->addRole($campaignId, $input, $user);
                break;
            case 'update_role':
                $roleId = (int) ($input['role_id'] ?? 0);
                $res = $controller->updateRole($roleId, $input, $user);
                break;
            case 'delete_role':
                $roleId = (int) ($input['role_id'] ?? 0);
                $res = $controller->deleteRole($roleId, $user);
                break;
            default:
                http_response_code(400);
                echo json_encode(['ok' => false, 'error' => 'Invalid action']);
                exit;
        }

        if (!$res['ok']) {
            $errors = $res['errors'] ?? [];
            $isNotFound = in_array('Campaign not found.', $errors, true)
                || in_array('Role not found.', $errors, true);
            http_response_code($isNotFound ? 404 : 422);
        }
        echo json_encode($res);
        exit;
    }

    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
} catch (RuntimeException $e) {
    $code = http_response_code();
    if ($code === 200 || $code === false) {
        http_response_code(403);
    }
    echo json_encode(['ok' => false, 'error' => $e->getMessage()]);
}
 catch (Throwable $e) {
    error_log('API campaigns error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Server error']);
}
