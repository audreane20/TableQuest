<?php
declare(strict_types=1);
namespace App\Model;

use PDO;
use PDOException;
use InvalidArgumentException;

final class UserModel
{
    public function __construct(private PDO $db) {}

    public static function email(string $email): string { return strtolower(trim($email)); }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare('SELECT u.id, u.name, u.email, u.owner_token, u.created_at, s.verified_at, COALESCE(s.session_version,0) AS session_version FROM users u LEFT JOIN account_security s ON s.user_id=u.id WHERE u.id=?');
        $query->execute([$id]);
        $user = $query->fetch() ?: null;
        if ($user) {
            $admin = $this->db->prepare('SELECT user_id FROM admin_users WHERE user_id=?');
            $admin->execute([$id]);
            $user['is_admin'] = (bool)$admin->fetchColumn();
        }
        return $user;
    }

    public function register(string $name, string $email, string $password, string $confirmation): array
    {
        $name = trim($name); $email = self::email($email);
        if ($name === '' || mb_strlen($name) > 100 || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException('auth_invalid_fields');
        }
        // PASSWORD_DEFAULT currently uses bcrypt: reject over 72 bytes rather than truncate.
        if (strlen($password) < 12 || strlen($password) > 72 || str_contains($password, "\0")) throw new InvalidArgumentException('auth_password_rule');
        if ($password !== $confirmation) throw new InvalidArgumentException('auth_password_mismatch');
        try {
            $query = $this->db->prepare('INSERT INTO users (name,email,password_hash,owner_token) VALUES (?,?,?,?)');
            $query->execute([$name,$email,password_hash($password,PASSWORD_DEFAULT),bin2hex(random_bytes(32))]);
        } catch (PDOException $e) {
            if (in_array((string)$e->getCode(),['23000','23505'],true)) throw new InvalidArgumentException('auth_register_failed');
            throw $e;
        }
        return $this->find((int)$this->db->lastInsertId());
    }

    public function authenticate(string $email, string $password): ?array
    {
        $query = $this->db->prepare('SELECT id,password_hash FROM users WHERE email=?');
        $query->execute([self::email($email)]);
        $record = $query->fetch();
        // Verify a real hash even for unknown emails, to reduce timing differences.
        $hash = $record['password_hash'] ?? '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $valid = password_verify($password,$hash);
        if (!$record || !$valid || strlen($password) > 72 || str_contains($password,"\0")) return null;
        if (password_needs_rehash($hash,PASSWORD_DEFAULT)) {
            $update = $this->db->prepare('UPDATE users SET password_hash=? WHERE id=?');
            $update->execute([password_hash($password,PASSWORD_DEFAULT),$record['id']]);
        }
        return $this->find((int)$record['id']);
    }

    public function attempt(string $email, string $ip): void
    {
        $now = time();
        $this->db->prepare('DELETE FROM auth_attempts WHERE attempted_at < ?')->execute([$now-900]);
        $identity = hash('sha256',self::email($email)); $address = hash('sha256',$ip);
        // Record first, so parallel requests cannot all pass an empty counter.
        $this->db->prepare('INSERT INTO auth_attempts (identity_key,ip_key,attempted_at) VALUES (?,?,?)')->execute([$identity,$address,$now]);
        $query = $this->db->prepare('SELECT COUNT(*) FROM auth_attempts WHERE identity_key=? AND attempted_at>=?');
        $query->execute([$identity,$now-900]);
        $identityCount = (int)$query->fetchColumn();
        $query = $this->db->prepare('SELECT COUNT(*) FROM auth_attempts WHERE ip_key=? AND attempted_at>=?');
        $query->execute([$address,$now-900]);
        if ($identityCount > 10 || (int)$query->fetchColumn() > 30) throw new InvalidArgumentException('auth_throttled');
    }

    public function claimReservations(string $guestOwner, string $userOwner): void
    {
        $this->db->prepare('UPDATE reservations SET owner_token=? WHERE owner_token=?')->execute([$userOwner,$guestOwner]);
    }
}
