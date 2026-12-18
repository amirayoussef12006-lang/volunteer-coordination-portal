<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth.php';

class CampaignController
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    /**
     * عرض الحملات مع بحث وفلترة + عدد الأدوار والسعة الإجمالية
     */
    public function index(array $filters = []): array
    {
        $sql = "
            SELECT
                c.campaign_id,
                c.org_id,
                c.title,
                c.description,
                c.location,
                c.start_date,
                c.end_date,
                c.status,
                c.created_at,
                o.org_name,
                o.city,
                COALESCE(SUM(r.capacity), 0) AS total_capacity,
                COUNT(r.role_id) AS roles_count
            FROM campaigns c
            INNER JOIN organizations o ON o.org_id = c.org_id
            LEFT JOIN campaign_roles r ON r.campaign_id = c.campaign_id
            WHERE 1=1
        ";

        $params = [];

        if (!empty($filters['q'])) {
            $term = '%' . trim((string) $filters['q']) . '%';
            $sql .= " AND (c.title LIKE :q1 OR c.description LIKE :q2 OR c.location LIKE :q3 OR o.org_name LIKE :q4)";
            $params[':q1'] = $term;
            $params[':q2'] = $term;
            $params[':q3'] = $term;
            $params[':q4'] = $term;
        }

        if (!empty($filters['status'])) {
            $allowedStatuses = ['draft', 'open', 'closed', 'completed', 'cancelled'];
            if (in_array($filters['status'], $allowedStatuses, true)) {
                $sql .= " AND c.status = :status";
                $params[':status'] = $filters['status'];
            }
        }

        if (!empty($filters['city'])) {
            $sql .= " AND o.city = :city";
            $params[':city'] = trim((string) $filters['city']);
        }

        if (!empty($filters['org_id'])) {
            $sql .= " AND c.org_id = :org_id";
            $params[':org_id'] = (int) $filters['org_id'];
        }

        $sql .= " GROUP BY c.campaign_id ORDER BY c.start_date ASC, c.campaign_id DESC";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * تفاصيل حملة واحدة مع أدوارها وعدد المسجلين المؤكدين في كل دور
     */
    public function show(int $campaignId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT c.*, o.org_name, o.city, o.organizer_id
            FROM campaigns c
            INNER JOIN organizations o ON o.org_id = c.org_id
            WHERE c.campaign_id = :id
            LIMIT 1
        ");
        $stmt->execute([':id' => $campaignId]);
        $campaign = $stmt->fetch();

        if (!$campaign) {
            return null;
        }

        $rolesStmt = $this->pdo->prepare("
            SELECT
                r.role_id,
                r.campaign_id,
                r.role_title,
                r.capacity,
                r.hours_credit,
                COALESCE(SUM(CASE WHEN reg.status = 'confirmed' THEN 1 ELSE 0 END), 0) AS confirmed_count,
                COALESCE(SUM(CASE WHEN reg.status = 'waitlist' THEN 1 ELSE 0 END), 0) AS waitlist_count
            FROM campaign_roles r
            LEFT JOIN registrations reg ON reg.role_id = r.role_id
            WHERE r.campaign_id = :campaign_id
            GROUP BY r.role_id
            ORDER BY r.role_id ASC
        ");
        $rolesStmt->execute([':campaign_id' => $campaignId]);
        $campaign['roles'] = $rolesStmt->fetchAll();

        return $campaign;
    }

    /**
     * إنشاء حملة جديدة (مع أدوار اختيارية في Transaction)
     */
    public function create(array $input, array $user): array
    {
        $this->assertOrganizerOrAdmin($user);

        $orgId = (int) ($input['org_id'] ?? 0);
        $title = trim((string) ($input['title'] ?? ''));
        $description = trim((string) ($input['description'] ?? ''));
        $location = trim((string) ($input['location'] ?? ''));
        $startDate = trim((string) ($input['start_date'] ?? ''));
        $endDate = trim((string) ($input['end_date'] ?? ''));
        $status = (string) ($input['status'] ?? 'open');

        $errors = $this->validateCampaignInput($orgId, $title, $location, $startDate, $endDate, $status);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $this->assertOrgOwnershipOrAdmin($orgId, $user);

        $roles = is_array($input['roles'] ?? null) ? $input['roles'] : [];

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare("
                INSERT INTO campaigns (org_id, title, description, location, start_date, end_date, status)
                VALUES (:org_id, :title, :description, :location, :start_date, :end_date, :status)
            ");
            $stmt->execute([
                ':org_id'      => $orgId,
                ':title'       => $title,
                ':description' => $description,
                ':location'    => $location,
                ':start_date'  => $startDate,
                ':end_date'    => $endDate,
                ':status'      => $status,
            ]);

            $campaignId = (int) $this->pdo->lastInsertId();

            foreach ($roles as $role) {
                $roleTitle = trim((string) ($role['role_title'] ?? ''));
                $capacity = (int) ($role['capacity'] ?? 0);
                $hours = (float) ($role['hours_credit'] ?? 0);
                if ($roleTitle !== '' && $capacity > 0) {
                    $this->insertRole($campaignId, $roleTitle, $capacity, $hours);
                }
            }

            $this->pdo->commit();
            return ['ok' => true, 'campaign_id' => $campaignId];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            error_log('Create campaign error: ' . $e->getMessage());
            return ['ok' => false, 'errors' => ['Failed to create campaign.']];
        }
    }

    /**
     * تعديل حملة موجودة
     */
    public function update(int $campaignId, array $input, array $user): array
    {
        $this->assertOrganizerOrAdmin($user);
        $existing = $this->show($campaignId);
        if (!$existing) {
            return ['ok' => false, 'errors' => ['Campaign not found.']];
        }

        $this->assertCampaignOwnershipOrAdmin($existing, $user);

        $orgId = (int) ($input['org_id'] ?? $existing['org_id']);
        if ($orgId !== (int) $existing['org_id']) {
            $this->assertOrgOwnershipOrAdmin($orgId, $user);
        }

        $title = trim((string) ($input['title'] ?? $existing['title']));
        $description = trim((string) ($input['description'] ?? $existing['description']));
        $location = trim((string) ($input['location'] ?? $existing['location']));
        $startDate = trim((string) ($input['start_date'] ?? $existing['start_date']));
        $endDate = trim((string) ($input['end_date'] ?? $existing['end_date']));
        $status = (string) ($input['status'] ?? $existing['status']);

        $errors = $this->validateCampaignInput($orgId, $title, $location, $startDate, $endDate, $status);
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $stmt = $this->pdo->prepare("
            UPDATE campaigns
            SET org_id = :org_id,
                title = :title,
                description = :description,
                location = :location,
                start_date = :start_date,
                end_date = :end_date,
                status = :status
            WHERE campaign_id = :id
        ");
        $stmt->execute([
            ':org_id'      => $orgId,
            ':title'       => $title,
            ':description' => $description,
            ':location'    => $location,
            ':start_date'  => $startDate,
            ':end_date'    => $endDate,
            ':status'      => $status,
            ':id'          => $campaignId,
        ]);

        return ['ok' => true, 'campaign_id' => $campaignId];
    }

    /**
     * حذف حملة
     */
    public function delete(int $campaignId, array $user): array
    {
        $this->assertOrganizerOrAdmin($user);
        $existing = $this->show($campaignId);
        if (!$existing) {
            return ['ok' => false, 'errors' => ['Campaign not found.']];
        }

        $this->assertCampaignOwnershipOrAdmin($existing, $user);

        $stmt = $this->pdo->prepare("DELETE FROM campaigns WHERE campaign_id = :id");
        $stmt->execute([':id' => $campaignId]);

        return ['ok' => true];
    }

    /**
     * إضافة دور جديد لحملة مع التحقق من السعة والساعات
     */
    public function addRole(int $campaignId, array $input, array $user): array
    {
        $this->assertOrganizerOrAdmin($user);
        $existing = $this->show($campaignId);
        if (!$existing) {
            return ['ok' => false, 'errors' => ['Campaign not found.']];
        }

        $this->assertCampaignOwnershipOrAdmin($existing, $user);

        $roleTitle = trim((string) ($input['role_title'] ?? ''));
        $capacity = (int) ($input['capacity'] ?? 0);
        $hours = (float) ($input['hours_credit'] ?? 0);

        $errors = [];
        if ($roleTitle === '') {
            $errors[] = 'Role title is required.';
        }
        if ($capacity < 1) {
            $errors[] = 'Capacity must be at least 1.';
        }
        if ($hours < 0) {
            $errors[] = 'Hours credit cannot be negative.';
        }
        if (!empty($errors)) {
            return ['ok' => false, 'errors' => $errors];
        }

        $roleId = $this->insertRole($campaignId, $roleTitle, $capacity, $hours);
        return ['ok' => true, 'role_id' => $roleId];
    }

    /**
     * تعديل سعة أو بيانات دور (مع منع تقليل السعة لأقل من عدد المؤكدين)
     */
    public function updateRole(int $roleId, array $input, array $user): array
    {
        $this->assertOrganizerOrAdmin($user);

        $stmt = $this->pdo->prepare("
            SELECT r.*, c.org_id, o.organizer_id
            FROM campaign_roles r
            INNER JOIN campaigns c ON c.campaign_id = r.campaign_id
            INNER JOIN organizations o ON o.org_id = c.org_id
            WHERE r.role_id = :role_id
            LIMIT 1
        ");
        $stmt->execute([':role_id' => $roleId]);
        $role = $stmt->fetch();

        if (!$role) {
            return ['ok' => false, 'errors' => ['Role not found.']];
        }

        $this->assertCampaignOwnershipOrAdmin($role, $user);

        $roleTitle = trim((string) ($input['role_title'] ?? $role['role_title']));
        $capacity = (int) ($input['capacity'] ?? $role['capacity']);
        $hours = (float) ($input['hours_credit'] ?? $role['hours_credit']);

        if ($roleTitle === '' || $capacity < 1 || $hours < 0) {
            return ['ok' => false, 'errors' => ['Invalid role data.']];
        }

        $countStmt = $this->pdo->prepare("
            SELECT COUNT(*) FROM registrations WHERE role_id = :role_id AND status = 'confirmed'
        ");
        $countStmt->execute([':role_id' => $roleId]);
        $confirmed = (int) $countStmt->fetchColumn();

        if ($capacity < $confirmed) {
            return ['ok' => false, 'errors' => ["Capacity cannot be less than confirmed volunteers ($confirmed)."]];
        }

        $upd = $this->pdo->prepare("
            UPDATE campaign_roles
            SET role_title = :title, capacity = :capacity, hours_credit = :hours
            WHERE role_id = :role_id
        ");
        $upd->execute([
            ':title'    => $roleTitle,
            ':capacity' => $capacity,
            ':hours'    => $hours,
            ':role_id'  => $roleId,
        ]);

        return ['ok' => true, 'role_id' => $roleId];
    }

    /**
     * حذف دور
     */
    public function deleteRole(int $roleId, array $user): array
    {
        $this->assertOrganizerOrAdmin($user);

        $stmt = $this->pdo->prepare("
            SELECT r.role_id, c.org_id, o.organizer_id
            FROM campaign_roles r
            INNER JOIN campaigns c ON c.campaign_id = r.campaign_id
            INNER JOIN organizations o ON o.org_id = c.org_id
            WHERE r.role_id = :role_id
            LIMIT 1
        ");
        $stmt->execute([':role_id' => $roleId]);
        $role = $stmt->fetch();

        if (!$role) {
            return ['ok' => false, 'errors' => ['Role not found.']];
        }

        $this->assertCampaignOwnershipOrAdmin($role, $user);

        $del = $this->pdo->prepare("DELETE FROM campaign_roles WHERE role_id = :role_id");
        $del->execute([':role_id' => $roleId]);

        return ['ok' => true];
    }

    private function insertRole(int $campaignId, string $roleTitle, int $capacity, float $hours): int
    {
        $stmt = $this->pdo->prepare("
            INSERT INTO campaign_roles (campaign_id, role_title, capacity, hours_credit)
            VALUES (:campaign_id, :role_title, :capacity, :hours_credit)
        ");
        $stmt->execute([
            ':campaign_id'  => $campaignId,
            ':role_title'   => $roleTitle,
            ':capacity'     => $capacity,
            ':hours_credit' => $hours,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    private function validateCampaignInput(
        int $orgId,
        string $title,
        string $location,
        string $startDate,
        string $endDate,
        string $status
    ): array {
        $errors = [];
        if ($orgId < 1) {
            $errors[] = 'Organization is required.';
        }
        if ($title === '' || mb_strlen($title) > 150) {
            $errors[] = 'Title is required and must be up to 150 characters.';
        }
        if ($location === '') {
            $errors[] = 'Location is required.';
        }
        $startTs = strtotime($startDate);
        $endTs = strtotime($endDate);
        if ($startTs === false || $endTs === false) {
            $errors[] = 'Valid start and end dates are required.';
        } elseif ($endTs < $startTs) {
            $errors[] = 'End date must be after or equal to start date.';
        }
        $allowedStatuses = ['draft', 'open', 'closed', 'completed', 'cancelled'];
        if (!in_array($status, $allowedStatuses, true)) {
            $errors[] = 'Invalid campaign status.';
        }
        return $errors;
    }

    private function assertOrganizerOrAdmin(array $user): void
    {
        $role = $user['role'] ?? '';
        if (!in_array($role, ['organizer', 'admin'], true)) {
            http_response_code(403);
            throw new RuntimeException('Forbidden');
        }
    }

    private function assertOrgOwnershipOrAdmin(int $orgId, array $user): void
    {
        if (($user['role'] ?? '') === 'admin') {
            return;
        }
        $stmt = $this->pdo->prepare("SELECT organizer_id FROM organizations WHERE org_id = :org_id LIMIT 1");
        $stmt->execute([':org_id' => $orgId]);
        $org = $stmt->fetch();
        if (!$org || (int) $org['organizer_id'] !== (int) $user['user_id']) {
            http_response_code(403);
            throw new RuntimeException('You do not own this organization.');
        }
    }

    private function assertCampaignOwnershipOrAdmin(array $campaign, array $user): void
    {
        if (($user['role'] ?? '') === 'admin') {
            return;
        }
        if ((int) ($campaign['organizer_id'] ?? 0) !== (int) $user['user_id']) {
            http_response_code(403);
            throw new RuntimeException('You do not own this campaign.');
        }
    }
}
