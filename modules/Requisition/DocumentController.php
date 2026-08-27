<?php
declare(strict_types=1);

namespace Modules\Requisition;

use PDO;
use Throwable;
use Database;
use Guard;
use Response;
use Modules\Identity\UserDirectory;
use Modules\Clearance\ClearanceGateway;

/**
 * MODULE: Requisition
 * -----------------------------------------------------------------------
 * Owns document request lifecycle and its API contract.
 *
 * Boundary rule:
 * - This controller writes only to document_requests and audit_logs.
 * - Student/admin authorization is handled through the shared Guard.
 * - Clearance eligibility is intentionally left behind a future
 *   Clearance-module contract rather than querying Clearance tables here.
 * -----------------------------------------------------------------------
 */
final class DocumentController
{
    private PDO $db;
    private UserDirectory $identity;
    private ClearanceGateway $clearance;

    private const STATUSES = [
        'Pending',
        'Approved',
        'Processing',
        'Ready for Pickup',
        'Completed',
    ];

    private const ALLOWED_TRANSITIONS = [
        'Pending'         => ['Approved'],
        'Approved'        => ['Processing'],
        'Processing'      => ['Ready for Pickup'],
        'Ready for Pickup'=> ['Completed'],
        'Completed'       => [],
    ];

    public function __construct()
    {
        $this->db = Database::getConnection();
        $this->identity = new UserDirectory();
        $this->clearance = new ClearanceGateway();
    }

    /**
     * POST /api/requisitions
     * Student creates a document request.
     */
    public function create(): void
    {
        $studentId = Guard::currentUserId();
        $input = $this->readJsonBody();

        $documentType = trim((string)($input['document_type'] ?? ''));
        $purpose      = trim((string)($input['purpose'] ?? ''));

        $errors = [];

        if ($documentType === '') {
            $errors['document_type'] = 'Document type is required.';
        } elseif (mb_strlen($documentType) > 100) {
            $errors['document_type'] = 'Document type must not exceed 100 characters.';
        }

        if ($purpose === '') {
            $errors['purpose'] = 'Purpose is required.';
        } elseif (mb_strlen($purpose) > 2000) {
            $errors['purpose'] = 'Purpose must not exceed 2000 characters.';
        }

        if ($errors !== []) {
            Response::error('Validation failed.', 422, $errors);
        }

        /*
         * Phase 3 note:
         * The database schema requires clearance_id, but the Modular Monolith
         * brief forbids the Requisition module from directly reading the
         * Clearance module's tables. Until Clearance exposes its internal
         * contract, this endpoint accepts the clearance_id created during
         * Phase 2 registration and stores it with the request.
         *
         * Phase 5 must replace this lookup with a Clearance-module contract
         * that verifies the registry is fully cleared before processing.
         */
        $clearanceId = $this->clearance->getRegistryIdForStudent($studentId);

        if ($clearanceId === null) {
            Response::error('A digital clearance registry is not available for this account.', 409);
        }

        $stmt = $this->db->prepare(
            'INSERT INTO document_requests
                (student_id, clearance_id, document_type, purpose, status)
             VALUES
                (:student_id, :clearance_id, :document_type, :purpose, "Pending")'
        );

        try {
            $stmt->execute([
                'student_id'   => $studentId,
                'clearance_id' => $clearanceId,
                'document_type'=> $documentType,
                'purpose'      => $purpose,
            ]);
        } catch (Throwable $e) {
            error_log('Requisition Create Error: ' . $e->getMessage());
            Response::error('Unable to create the document request.', 500);
        }

        $requestId = (int)$this->db->lastInsertId();

        Response::success(
            'Document request submitted successfully.',
            ['request_id' => $requestId, 'status' => 'Pending'],
            201
        );
    }

    /**
     * GET /api/requisitions/mine
     * Student sees their own requests.
     */
    public function mine(): void
    {
        $studentId = Guard::currentUserId();

        $stmt = $this->db->prepare(
            'SELECT
                id,
                document_type,
                purpose,
                status,
                created_at,
                updated_at
             FROM document_requests
             WHERE student_id = :student_id
             ORDER BY created_at DESC, id DESC'
        );
        $stmt->execute(['student_id' => $studentId]);

        Response::success('Requests retrieved.', [
            'requests' => $stmt->fetchAll(),
        ]);
    }

    /**
     * GET /api/requisitions/{id}
     * Student sees one of their own requests.
     */
    public function show(int $requestId): void
    {
        $studentId = Guard::currentUserId();

        if ($requestId < 1) {
            Response::error('Invalid request ID.', 422);
        }

        $stmt = $this->db->prepare(
            'SELECT
                id,
                document_type,
                purpose,
                status,
                created_at,
                updated_at
             FROM document_requests
             WHERE id = :id AND student_id = :student_id
             LIMIT 1'
        );
        $stmt->execute([
            'id'         => $requestId,
            'student_id' => $studentId,
        ]);

        $request = $stmt->fetch();

        if ($request === false) {
            Response::error('Request not found.', 404);
        }

        Response::success('Request retrieved.', ['request' => $request]);
    }

    /**
     * GET /api/admin/requisitions
     * Admin dashboard list + summary.
     */
    public function adminList(): void
    {
        Guard::requireRole('admin');

        $summaryStmt = $this->db->query(
            'SELECT
                COUNT(*) AS total,
                SUM(status = "Pending") AS pending,
                SUM(status = "Approved") AS approved,
                SUM(status = "Processing") AS processing,
                SUM(status = "Ready for Pickup") AS ready_for_pickup,
                SUM(status = "Completed") AS completed
             FROM document_requests'
        );

        $summary = $summaryStmt->fetch() ?: [
            'total' => 0,
            'pending' => 0,
            'approved' => 0,
            'processing' => 0,
            'ready_for_pickup' => 0,
            'completed' => 0,
        ];

        foreach ($summary as $key => $value) {
            $summary[$key] = (int)($value ?? 0);
        }

        $stmt = $this->db->query(
            'SELECT
                id,
                student_id,
                document_type,
                purpose,
                status,
                created_at,
                updated_at
             FROM document_requests
             ORDER BY created_at DESC, id DESC'
        );

        $requests = $stmt->fetchAll();
        $studentIds = array_map(
            static fn (array $row): int => (int) $row['student_id'],
            $requests
        );
        $students = $this->identity->findStudentsByIds($studentIds);

        foreach ($requests as &$request) {
            $identity = $students[(int) $request['student_id']] ?? [];
            $request['student_number'] = $identity['student_id'] ?? null;
            $request['first_name'] = $identity['first_name'] ?? null;
            $request['last_name'] = $identity['last_name'] ?? null;
        }
        unset($request);

        Response::success('Administrative requests retrieved.', [
            'summary' => $summary,
            'requests' => $requests,
        ]);
    }

    /**
     * PATCH /api/admin/requisitions/{id}/status
     * Admin advances a request through the fixed lifecycle.
     */
    public function updateStatus(int $requestId): void
    {
        Guard::requireRole('admin');

        if ($requestId < 1) {
            Response::error('Invalid request ID.', 422);
        }

        $input = $this->readJsonBody();
        $newStatus = trim((string)($input['status'] ?? ''));

        if (!in_array($newStatus, self::STATUSES, true)) {
            Response::error('Invalid request status.', 422, [
                'status' => 'Allowed statuses: ' . implode(', ', self::STATUSES),
            ]);
        }

        $stmt = $this->db->prepare(
            'SELECT id, student_id, status, document_type
             FROM document_requests
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $requestId]);

        $request = $stmt->fetch();

        if ($request === false) {
            Response::error('Request not found.', 404);
        }

        $currentStatus = (string)$request['status'];
        $allowedNext = self::ALLOWED_TRANSITIONS[$currentStatus] ?? [];

        if (!in_array($newStatus, $allowedNext, true)) {
            Response::error(
                'Invalid status transition.',
                409,
                [
                    'current_status' => $currentStatus,
                    'requested_status' => $newStatus,
                    'allowed_next_statuses' => $allowedNext,
                ]
            );
        }

        if ($newStatus === 'Processing' && !$this->clearance->isFullyCleared((int) $request['student_id'])) {
            Response::error(
                'Request cannot enter Processing because the student is not fully digitally cleared.',
                409
            );
        }

        $adminId = Guard::currentUserId();

        $this->db->beginTransaction();

        try {
            $update = $this->db->prepare(
                'UPDATE document_requests
                 SET status = :status
                 WHERE id = :id'
            );
            $update->execute([
                'status' => $newStatus,
                'id'     => $requestId,
            ]);

            /*
             * Cross-cutting audit logging is intentionally recorded here.
             * The module does not own the audit log schema, but it is the
             * approved system-wide audit surface from the architecture brief.
             */
            $audit = $this->db->prepare(
                'INSERT INTO audit_logs
                    (admin_id, action, module, details)
                 VALUES
                    (:admin_id, :action, "Requisition", :details)'
            );
            $audit->execute([
                'admin_id' => $adminId,
                'action'   => 'Update document request status',
                'details'  => json_encode([
                    'request_id'   => $requestId,
                    'document_type'=> $request['document_type'],
                    'old_status'   => $currentStatus,
                    'new_status'   => $newStatus,
                    'student_id'   => (int)$request['student_id'],
                ], JSON_UNESCAPED_SLASHES),
            ]);

            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            error_log('Requisition Status Error: ' . $e->getMessage());
            Response::error('Unable to update request status.', 500);
        }

        /*
         * SMS integration belongs to the cross-cutting notification/SMS
         * engine. It is intentionally not embedded in this controller.
         */
        Response::success('Request status updated successfully.', [
            'request_id' => $requestId,
            'old_status' => $currentStatus,
            'new_status' => $newStatus,
        ]);
    }

    private function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '{}', true);

        return is_array($decoded) ? $decoded : [];
    }
}
