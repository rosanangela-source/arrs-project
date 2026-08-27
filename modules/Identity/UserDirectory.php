<?php
declare(strict_types=1);

namespace Modules\Identity;

use PDO;
use Database;

final class UserDirectory
{
    private PDO $db;

    public function __construct()
    {
        $this->db = Database::getConnection();
    }

    /** @param int[] $userIds */
    public function findStudentsByIds(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($userIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $stmt = $this->db->prepare(
            "SELECT id, student_id, first_name, last_name
             FROM users
             WHERE role = 'student' AND id IN ($placeholders)"
        );
        $stmt->execute($userIds);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['id']] = $row;
        }

        return $result;
    }
}
