<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class AuthAttemptModel
{
    public function __construct(private PDO $db) {}

    public function recordContact(string $ipKey, int $now): int
    {
        $this->db
            ->prepare('INSERT INTO auth_attempts(identity_key,ip_key,attempted_at) VALUES(?,?,?)')
            ->execute(['contact', $ipKey, $now]);
        $statement = $this->db->prepare(
            'SELECT COUNT(*) FROM auth_attempts WHERE ip_key=? AND attempted_at>=?',
        );
        $statement->execute([$ipKey, $now - 900]);
        return (int) $statement->fetchColumn();
    }
}
