<?php

declare(strict_types=1);

namespace App\Domains\Personnel;

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use InvalidArgumentException;
use PDO;
use Throwable;

/**
 * Super Admin Controller for Master Data & Audit Logs.
 * Handles CRUD operations for common problems, asset types, service types, and audit logging.
 */
class MasterDataController
{
    private PDO $db;

    public function __construct(?PDO $db = null)
    {
        $this->db = $db ?: Database::getConnection();
    }

    /**
     * GET /api/admin/master-data/problems
     * Returns all common problem types (active and inactive).
     */
    public function handleGetProblems(Request $request): Response
    {
        $stmt = Database::queryStatement($this->db, "
            SELECT common_problem_id, problem_name, description, is_active
            FROM COMMON_PROBLEM
            ORDER BY is_active DESC, problem_name ASC
        ");
        $problems = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return Response::json([
            'status' => 'success',
            'problems' => $problems,
        ]);
    }

    /**
     * POST /api/admin/master-data/problems
     * Creates a new common problem type.
     */
    public function handleCreateProblem(Request $request): Response
    {
        $name = trim((string) $request->input('problem_name', ''));
        $desc = trim((string) $request->input('description', ''));

        if ($name === '' || mb_strlen($name) > 150) {
            return Response::json(['status' => 'error', 'message' => 'Problem name is required (up to 150 characters).'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                INSERT INTO COMMON_PROBLEM (problem_name, description, is_active)
                VALUES (:problem_name, :description, 1)
            ");
            $stmt->bindValue(':problem_name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':description', $desc !== '' ? $desc : null, PDO::PARAM_STR);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => "Common problem '{$name}' created successfully.",
                'common_problem_id' => (int) $this->db->lastInsertId(),
            ], 201);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return Response::json(['status' => 'error', 'message' => "A problem type named '{$name}' already exists."], 422);
            }
            error_log('Create Problem Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create problem type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/problems/update
     */
    public function handleUpdateProblem(Request $request): Response
    {
        $id = filter_var($request->input('common_problem_id'), FILTER_VALIDATE_INT);
        $name = trim((string) $request->input('problem_name', ''));
        $desc = trim((string) $request->input('description', ''));

        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid problem ID is required.'], 422);
        }
        if ($name === '' || mb_strlen($name) > 150) {
            return Response::json(['status' => 'error', 'message' => 'Problem name is required (up to 150 characters).'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                UPDATE COMMON_PROBLEM
                SET problem_name = :problem_name, description = :description
                WHERE common_problem_id = :id
            ");
            $stmt->bindValue(':problem_name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':description', $desc !== '' ? $desc : null, PDO::PARAM_STR);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => 'Problem type updated successfully.',
            ]);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return Response::json(['status' => 'error', 'message' => "A problem type named '{$name}' already exists."], 422);
            }
            error_log('Update Problem Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update problem type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/problems/toggle
     */
    public function handleToggleProblem(Request $request): Response
    {
        $id = filter_var($request->input('common_problem_id'), FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid problem ID is required.'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                UPDATE COMMON_PROBLEM
                SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END
                WHERE common_problem_id = :id
            ");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => 'Problem type active status toggled.',
            ]);
        } catch (Throwable $e) {
            error_log('Toggle Problem Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to toggle problem type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/problems/delete
     */
    public function handleDeleteProblem(Request $request): Response
    {
        return $this->deleteMasterRecord(
            $request,
            'common_problem_id',
            'COMMON_PROBLEM',
            'TICKET',
            'Problem type',
            'Cannot delete this problem type because it is referenced by existing tickets. Deactivate it instead.'
        );
    }

    /**
     * GET /api/admin/master-data/asset-types
     */
    public function handleGetAssetTypes(Request $request): Response
    {
        $stmt = Database::queryStatement($this->db, "
            SELECT asset_type_id, type_name, description, is_active
            FROM ASSET_TYPE
            ORDER BY is_active DESC, type_name ASC
        ");
        $types = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return Response::json([
            'status' => 'success',
            'asset_types' => $types,
        ]);
    }

    /**
     * POST /api/admin/master-data/asset-types
     */
    public function handleCreateAssetType(Request $request): Response
    {
        $name = trim((string) $request->input('type_name', ''));
        $desc = trim((string) $request->input('description', ''));

        if ($name === '' || mb_strlen($name) > 100) {
            return Response::json(['status' => 'error', 'message' => 'Asset type name is required (up to 100 characters).'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                INSERT INTO ASSET_TYPE (type_name, description, is_active)
                VALUES (:type_name, :description, 1)
            ");
            $stmt->bindValue(':type_name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':description', $desc !== '' ? $desc : null, PDO::PARAM_STR);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => "Asset type '{$name}' created successfully.",
                'asset_type_id' => (int) $this->db->lastInsertId(),
            ], 201);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return Response::json(['status' => 'error', 'message' => "An asset type named '{$name}' already exists."], 422);
            }
            error_log('Create Asset Type Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create asset type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/asset-types/update
     */
    public function handleUpdateAssetType(Request $request): Response
    {
        $id = filter_var($request->input('asset_type_id'), FILTER_VALIDATE_INT);
        $name = trim((string) $request->input('type_name', ''));
        $desc = trim((string) $request->input('description', ''));

        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid asset type ID is required.'], 422);
        }
        if ($name === '' || mb_strlen($name) > 100) {
            return Response::json(['status' => 'error', 'message' => 'Asset type name is required (up to 100 characters).'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                UPDATE ASSET_TYPE
                SET type_name = :type_name, description = :description
                WHERE asset_type_id = :id
            ");
            $stmt->bindValue(':type_name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':description', $desc !== '' ? $desc : null, PDO::PARAM_STR);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => 'Asset type updated successfully.',
            ]);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return Response::json(['status' => 'error', 'message' => "An asset type named '{$name}' already exists."], 422);
            }
            error_log('Update Asset Type Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update asset type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/asset-types/toggle
     */
    public function handleToggleAssetType(Request $request): Response
    {
        $id = filter_var($request->input('asset_type_id'), FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid asset type ID is required.'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                UPDATE ASSET_TYPE
                SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END
                WHERE asset_type_id = :id
            ");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => 'Asset type active status toggled.',
            ]);
        } catch (Throwable $e) {
            error_log('Toggle Asset Type Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to toggle asset type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/asset-types/delete
     */
    public function handleDeleteAssetType(Request $request): Response
    {
        return $this->deleteMasterRecord(
            $request,
            'asset_type_id',
            'ASSET_TYPE',
            'ASSET',
            'Asset type',
            'Cannot delete this asset type because it is assigned to existing assets. Deactivate it instead.'
        );
    }

    /**
     * GET /api/admin/master-data/service-types
     */
    public function handleGetServiceTypes(Request $request): Response
    {
        $stmt = Database::queryStatement($this->db, "
            SELECT service_type_id, service_name, is_active
            FROM SERVICE_TYPE
            ORDER BY is_active DESC, service_name ASC
        ");
        $types = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return Response::json([
            'status' => 'success',
            'service_types' => $types,
        ]);
    }

    /**
     * POST /api/admin/master-data/service-types
     */
    public function handleCreateServiceType(Request $request): Response
    {
        $name = trim((string) $request->input('service_name', ''));

        if ($name === '' || mb_strlen($name) > 100) {
            return Response::json(['status' => 'error', 'message' => 'Service name is required (up to 100 characters).'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                INSERT INTO SERVICE_TYPE (service_name, is_active)
                VALUES (:service_name, 1)
            ");
            $stmt->bindValue(':service_name', $name, PDO::PARAM_STR);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => "Service type '{$name}' created successfully.",
                'service_type_id' => (int) $this->db->lastInsertId(),
            ], 201);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return Response::json(['status' => 'error', 'message' => "A service type named '{$name}' already exists."], 422);
            }
            error_log('Create Service Type Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to create service type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/service-types/update
     */
    public function handleUpdateServiceType(Request $request): Response
    {
        $id = filter_var($request->input('service_type_id'), FILTER_VALIDATE_INT);
        $name = trim((string) $request->input('service_name', ''));

        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid service type ID is required.'], 422);
        }
        if ($name === '' || mb_strlen($name) > 100) {
            return Response::json(['status' => 'error', 'message' => 'Service name is required (up to 100 characters).'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                UPDATE SERVICE_TYPE
                SET service_name = :service_name
                WHERE service_type_id = :id
            ");
            $stmt->bindValue(':service_name', $name, PDO::PARAM_STR);
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => 'Service type updated successfully.',
            ]);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), 'Duplicate entry') !== false) {
                return Response::json(['status' => 'error', 'message' => "A service type named '{$name}' already exists."], 422);
            }
            error_log('Update Service Type Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to update service type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/service-types/toggle
     */
    public function handleToggleServiceType(Request $request): Response
    {
        $id = filter_var($request->input('service_type_id'), FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => 'A valid service type ID is required.'], 422);
        }

        try {
            $stmt = $this->db->prepare("
                UPDATE SERVICE_TYPE
                SET is_active = CASE WHEN is_active = 1 THEN 0 ELSE 1 END
                WHERE service_type_id = :id
            ");
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => 'Service type active status toggled.',
            ]);
        } catch (Throwable $e) {
            error_log('Toggle Service Type Error: ' . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => 'Unable to toggle service type.'], 500);
        }
    }

    /**
     * POST /api/admin/master-data/service-types/delete
     */
    public function handleDeleteServiceType(Request $request): Response
    {
        return $this->deleteMasterRecord(
            $request,
            'service_type_id',
            'SERVICE_TYPE',
            'JOB_SERVICE_TYPE',
            'Service type',
            'Cannot delete this service type because it is used in existing maintenance service jobs. Deactivate it instead.'
        );
    }

    /**
     * Shared safe-delete helper for master data lookup tables.
     */
    private function deleteMasterRecord(
        Request $request,
        string $idField,
        string $table,
        string $refTable,
        string $label,
        string $inUseMessage
    ): Response {
        $id = filter_var($request->input($idField), FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            return Response::json(['status' => 'error', 'message' => "A valid {$label} ID is required."], 422);
        }

        try {
            $existsStmt = $this->db->prepare("SELECT 1 FROM {$table} WHERE {$idField} = :id LIMIT 1");
            $existsStmt->bindValue(':id', $id, PDO::PARAM_INT);
            $existsStmt->execute();
            if ($existsStmt->fetchColumn() === false) {
                return Response::json(['status' => 'error', 'message' => "{$label} not found."], 404);
            }

            $refStmt = $this->db->prepare("SELECT COUNT(*) FROM {$refTable} WHERE {$idField} = :id");
            $refStmt->bindValue(':id', $id, PDO::PARAM_INT);
            $refStmt->execute();
            if ((int) $refStmt->fetchColumn() > 0) {
                return Response::json(['status' => 'error', 'message' => $inUseMessage], 409);
            }

            $delStmt = $this->db->prepare("DELETE FROM {$table} WHERE {$idField} = :id");
            $delStmt->bindValue(':id', $id, PDO::PARAM_INT);
            $delStmt->execute();

            return Response::json([
                'status' => 'success',
                'message' => "{$label} deleted successfully.",
            ]);
        } catch (Throwable $e) {
            if (strpos($e->getMessage(), '1451') !== false || stripos($e->getMessage(), 'foreign key') !== false) {
                return Response::json(['status' => 'error', 'message' => $inUseMessage], 409);
            }
            error_log("Delete {$label} Error: " . $e->getMessage());
            return Response::json(['status' => 'error', 'message' => "Unable to delete {$label}."], 500);
        }
    }

    /**
     * GET /api/admin/audit-logs
     * Returns operational audit trail events across tickets, asset conditions, and transfers.
     */
    public function handleGetAuditLogs(Request $request): Response
    {
        $limit = max(1, min(200, (int) $request->getQuery('limit', 50)));
        $offset = max(0, (int) $request->getQuery('offset', 0));
        $category = trim((string) $request->getQuery('category', 'tickets'));
        if (!in_array($category, ['tickets', 'assets', 'transfers'], true)) {
            $category = 'tickets';
        }
        $eventType = trim((string) $request->getQuery('event_type', ''));
        $search = trim((string) $request->getQuery('search', ''));
        $startDate = trim((string) $request->getQuery('start_date', ''));
        $endDate = trim((string) $request->getQuery('end_date', ''));

        $where = [];
        $params = [];

        if ($category === 'assets') {
            if ($search !== '') {
                $where[] = '(a.serial_number LIKE :s1 OR u.full_name LIKE :s2 OR u.username LIKE :s3 OR ach.observations LIKE :s4)';
                $pattern = '%' . $search . '%';
                $params[':s1'] = $pattern;
                $params[':s2'] = $pattern;
                $params[':s3'] = $pattern;
                $params[':s4'] = $pattern;
            }
            if ($startDate !== '') {
                $where[] = 'ach.verified_at >= :start_date';
                $params[':start_date'] = $startDate . ' 00:00:00';
            }
            if ($endDate !== '') {
                $where[] = 'ach.verified_at <= :end_date';
                $params[':end_date'] = $endDate . ' 23:59:59';
            }
            $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

            $countStmt = $this->db->prepare("
                SELECT COUNT(*)
                FROM ASSET_CONDITION_HISTORY ach
                JOIN ASSET a ON a.asset_id = ach.asset_id
                LEFT JOIN APP_USER u ON u.user_id = ach.verified_by
                {$whereClause}
            ");
            foreach ($params as $k => $v) {
                $countStmt->bindValue($k, $v);
            }
            $countStmt->execute();
            $total = (int) $countStmt->fetchColumn();

            $sql = "
                SELECT 
                    ach.condition_history_id AS event_id,
                    ach.asset_id,
                    a.serial_number AS ticket_number,
                    ach.verified_by AS actor_user_id,
                    u.full_name AS actor_name,
                    u.username AS actor_username,
                    'condition_verification' AS event_type,
                    NULL AS from_status,
                    ach.condition_value AS to_status,
                    ach.observations AS event_details,
                    ach.verification_method AS reason,
                    ach.verified_at AS occurred_at,
                    'assets' AS category
                FROM ASSET_CONDITION_HISTORY ach
                JOIN ASSET a ON a.asset_id = ach.asset_id
                LEFT JOIN APP_USER u ON u.user_id = ach.verified_by
                {$whereClause}
                ORDER BY ach.verified_at DESC, ach.condition_history_id DESC
                LIMIT :limit OFFSET :offset
            ";
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } elseif ($category === 'transfers') {
            if ($search !== '') {
                $where[] = '(a.serial_number LIKE :s1 OR u.full_name LIKE :s2 OR u.username LIKE :s3)';
                $pattern = '%' . $search . '%';
                $params[':s1'] = $pattern;
                $params[':s2'] = $pattern;
                $params[':s3'] = $pattern;
            }
            if ($startDate !== '') {
                $where[] = 'atr.requested_at >= :start_date';
                $params[':start_date'] = $startDate . ' 00:00:00';
            }
            if ($endDate !== '') {
                $where[] = 'atr.requested_at <= :end_date';
                $params[':end_date'] = $endDate . ' 23:59:59';
            }
            $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

            $countStmt = $this->db->prepare("
                SELECT COUNT(*)
                FROM ASSET_TRANSFER atr
                JOIN ASSET a ON a.asset_id = atr.asset_id
                LEFT JOIN APP_USER u ON u.user_id = atr.transferred_by
                {$whereClause}
            ");
            foreach ($params as $k => $v) {
                $countStmt->bindValue($k, $v);
            }
            $countStmt->execute();
            $total = (int) $countStmt->fetchColumn();

            $sql = "
                SELECT 
                    atr.asset_transfer_id AS event_id,
                    atr.asset_id,
                    a.serial_number AS ticket_number,
                    atr.transferred_by AS actor_user_id,
                    u.full_name AS actor_name,
                    u.username AS actor_username,
                    'asset_transfer' AS event_type,
                    atr.transfer_type AS from_status,
                    atr.status AS to_status,
                    CONCAT('Transfer to unit ', atr.destination_org_unit_id) AS event_details,
                    NULL AS reason,
                    atr.requested_at AS occurred_at,
                    'transfers' AS category
                FROM ASSET_TRANSFER atr
                JOIN ASSET a ON a.asset_id = atr.asset_id
                LEFT JOIN APP_USER u ON u.user_id = atr.transferred_by
                {$whereClause}
                ORDER BY atr.requested_at DESC, atr.asset_transfer_id DESC
                LIMIT :limit OFFSET :offset
            ";
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } else {
            // Default: 'tickets'
            if ($eventType !== '') {
                if ($eventType === 'rejected') {
                    $where[] = "te.event_type IN ('rejected', 'ticket_rejected', 'reassignment_rejected', 'department_rejected')";
                } else {
                    $where[] = 'te.event_type = :event_type';
                    $params[':event_type'] = $eventType;
                }
            }

            if ($search !== '') {
                $where[] = '(t.ticket_number LIKE :s1 OR u.full_name LIKE :s2 OR u.username LIKE :s3 OR te.event_details LIKE :s4)';
                $searchPattern = '%' . $search . '%';
                $params[':s1'] = $searchPattern;
                $params[':s2'] = $searchPattern;
                $params[':s3'] = $searchPattern;
                $params[':s4'] = $searchPattern;
            }

            if ($startDate !== '') {
                $where[] = 'te.occurred_at >= :start_date';
                $params[':start_date'] = $startDate . ' 00:00:00';
            }
            if ($endDate !== '') {
                $where[] = 'te.occurred_at <= :end_date';
                $params[':end_date'] = $endDate . ' 23:59:59';
            }

            $whereClause = $where !== [] ? 'WHERE ' . implode(' AND ', $where) : '';

            // Total count
            $countStmt = $this->db->prepare("
                SELECT COUNT(*)
                FROM TICKET_EVENT te
                LEFT JOIN TICKET t ON t.ticket_id = te.ticket_id
                LEFT JOIN APP_USER u ON u.user_id = te.actor_user_id
                {$whereClause}
            ");
            foreach ($params as $k => $v) {
                $countStmt->bindValue($k, $v);
            }
            $countStmt->execute();
            $total = (int) $countStmt->fetchColumn();

            // Data rows
            $sql = "
                SELECT 
                    te.event_id,
                    te.ticket_id,
                    t.ticket_number,
                    te.actor_user_id,
                    u.full_name AS actor_name,
                    u.username AS actor_username,
                    te.event_type,
                    te.from_status,
                    te.to_status,
                    te.event_details,
                    te.reason,
                    te.occurred_at,
                    'tickets' AS category
                FROM TICKET_EVENT te
                LEFT JOIN TICKET t ON t.ticket_id = te.ticket_id
                LEFT JOIN APP_USER u ON u.user_id = te.actor_user_id
                {$whereClause}
                ORDER BY te.occurred_at DESC, te.event_id DESC
                LIMIT :limit OFFSET :offset
            ";
            $stmt = $this->db->prepare($sql);
            foreach ($params as $k => $v) {
                $stmt->bindValue($k, $v);
            }
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
            $stmt->execute();
            $logs = $stmt->fetchAll(PDO::FETCH_ASSOC);
        }

        return Response::json([
            'status' => 'success',
            'category' => $category,
            'audit_logs' => $logs,
            'total' => $total,
            'total_count' => $total,
            'limit' => $limit,
            'offset' => $offset,
        ]);
    }
}
