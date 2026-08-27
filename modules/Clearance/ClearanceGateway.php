<?php
declare(strict_types=1);

namespace Modules\Clearance;

use PDO;
use Database;

/**
 * Explicit read-only contract consumed by Requisition.
 * Clearance owns all knowledge of clearance_registry and office_signatures.
 */
final class ClearanceGateway
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    public function getRegistryIdForStudent(int $studentId): ?int
    {
        $stmt = $this->db->prepare(
            'SELECT id FROM clearance_registry
             WHERE student_id = :student_id LIMIT 1'
        );
        $stmt->execute(['student_id' => $studentId]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    public function isFullyCleared(int $studentId): bool
    {
        $stmt = $this->db->prepare(
            'SELECT cr.overall_status
             FROM clearance_registry cr
             WHERE cr.student_id = :student_id LIMIT 1'
        );
        $stmt->execute(['student_id' => $studentId]);

        if ($stmt->fetchColumn() !== 'cleared') {
            return false;
        }

        $stmt = $this->db->prepare(
            'SELECT COUNT(*)
             FROM office_signatures os
             INNER JOIN clearance_registry cr ON cr.id = os.clearance_id
             WHERE cr.student_id = :student_id
               AND os.status <> "cleared"'
        );
        $stmt->execute(['student_id' => $studentId]);

        return (int) $stmt->fetchColumn() === 0;
    }
}
