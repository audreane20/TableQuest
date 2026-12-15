<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use PDOException;
use InvalidArgumentException;

final class UserModel
{
    public function __construct(private PDO $db) {}

    public static function email(string $email): string
    {
        return strtolower(trim($email));
    }

    public function find(int $id): ?array
    {
        $query = $this->db->prepare(
            'SELECT u.id, u.name, u.email, u.phone, u.blocked, u.owner_token, u.created_at, s.verified_at, COALESCE(s.session_version,0) AS session_version FROM users u LEFT JOIN account_security s ON s.user_id=u.id WHERE u.id=?',
        );
        $query->execute([$id]);
        $user = $query->fetch() ?: null;
        if ($user) {
            $admin = $this->db->prepare('SELECT user_id FROM admin_users WHERE user_id=?');
            $admin->execute([$id]);
            $user['is_admin'] = (bool) $admin->fetchColumn();
        }
        return $user;
    }

    public function register(
        string $name,
        string $email,
        string $password,
        string $confirmation,
        string $phone = '',
    ): array {
        $name = trim($name);
        $email = self::email($email);
        $phone = trim($phone);
        if (
            $name === '' ||
            mb_strlen($name) > 100 ||
            strlen($email) > 254 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new InvalidArgumentException('auth_invalid_fields');
        }
        if (!self::validPhone($phone)) {
            throw new InvalidArgumentException('profile_invalid_phone');
        }
        if (!self::validPassword($password)) {
            throw new InvalidArgumentException('auth_password_rule');
        }
        if ($password !== $confirmation) {
            throw new InvalidArgumentException('auth_password_mismatch');
        }
        try {
            $query = $this->db->prepare(
                'INSERT INTO users (name,email,phone,password_hash,owner_token) VALUES (?,?,?,?,?)',
            );
            $query->execute([
                $name,
                $email,
                $phone,
                password_hash($password, PASSWORD_DEFAULT),
                bin2hex(random_bytes(32)),
            ]);
        } catch (PDOException $e) {
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw new InvalidArgumentException('auth_register_failed');
            }
            throw $e;
        }
        return $this->find((int) $this->db->lastInsertId());
    }

    public static function validPassword(string $password): bool
    {
        // PASSWORD_DEFAULT currently uses bcrypt, which truncates after 72 bytes.
        return strlen($password) >= 8 &&
            strlen($password) <= 72 &&
            !str_contains($password, "\0") &&
            preg_match('/[A-Z]/', $password) === 1 &&
            preg_match('/[a-z]/', $password) === 1 &&
            preg_match('/[0-9]/', $password) === 1;
    }

    public static function validPhone(string $phone): bool
    {
        $phone = trim($phone);
        if ($phone === '') {
            return true;
        }
        $digits = preg_match_all('/[0-9]/', $phone);
        return strlen($phone) <= 30 &&
            $digits >= 7 &&
            $digits <= 15 &&
            preg_match('/^[0-9+(). -]+$/D', $phone) === 1;
    }

    public function saveProfile(int $id, string $name, string $email, string $phone): array
    {
        $name = trim($name);
        $email = self::email($email);
        $phone = trim($phone);
        if (
            $name === '' ||
            mb_strlen($name) > 100 ||
            strlen($email) > 254 ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            throw new InvalidArgumentException('auth_invalid_fields');
        }
        if (!self::validPhone($phone)) {
            throw new InvalidArgumentException('profile_invalid_phone');
        }
        $current = $this->find($id);
        if (!$current) {
            throw new InvalidArgumentException('not_found');
        }
        $this->db->beginTransaction();
        try {
            $this->db
                ->prepare('UPDATE users SET name=?,email=?,phone=? WHERE id=?')
                ->execute([$name, $email, $phone, $id]);
            if ($email !== $current['email']) {
                $q = $this->db->prepare('SELECT user_id FROM account_security WHERE user_id=?');
                $q->execute([$id]);
                if (!$q->fetchColumn()) {
                    $this->db
                        ->prepare('INSERT INTO account_security (user_id) VALUES (?)')
                        ->execute([$id]);
                }
                $this->db
                    ->prepare(
                        'UPDATE account_security SET verified_at=NULL,session_version=session_version+1 WHERE user_id=?',
                    )
                    ->execute([$id]);
                $this->db->prepare('DELETE FROM account_tokens WHERE user_id=?')->execute([$id]);
            }
            $this->db->commit();
        } catch (PDOException $e) {
            $this->db->rollBack();
            if (in_array((string) $e->getCode(), ['23000', '23505'], true)) {
                throw new InvalidArgumentException('profile_email_taken');
            }
            throw $e;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
        return $this->find($id);
    }

    public function authenticate(string $email, string $password): ?array
    {
        $query = $this->db->prepare('SELECT id,password_hash FROM users WHERE email=?');
        $query->execute([self::email($email)]);
        $record = $query->fetch();
        // Verify a real hash even for unknown emails, to reduce timing differences.
        $hash =
            $record['password_hash'] ??
            '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';
        $valid = password_verify($password, $hash);
        if (!$record || !$valid || strlen($password) > 72 || str_contains($password, "\0")) {
            return null;
        }
        if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
            $update = $this->db->prepare('UPDATE users SET password_hash=? WHERE id=?');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $record['id']]);
        }
        $user = $this->find((int) $record['id']);
        return $user && !$user['blocked'] ? $user : null;
    }

    public function setBlocked(int $id, bool $blocked, int $actor): void
    {
        $user = $this->find($id);
        if (!$user) {
            throw new InvalidArgumentException('not_found');
        }
        if ($id === $actor || $user['is_admin']) {
            throw new InvalidArgumentException('admin_block_protected');
        }
        $this->db->beginTransaction();
        try {
            $this->db
                ->prepare('UPDATE users SET blocked=? WHERE id=?')
                ->execute([$blocked ? 1 : 0, $id]);
            $insert =
                $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? 'INSERT IGNORE'
                    : 'INSERT OR IGNORE';
            $this->db
                ->prepare($insert . ' INTO account_security (user_id) VALUES (?)')
                ->execute([$id]);
            $this->db
                ->prepare(
                    'UPDATE account_security SET session_version=session_version+1 WHERE user_id=?',
                )
                ->execute([$id]);
            $this->db->prepare('DELETE FROM account_tokens WHERE user_id=?')->execute([$id]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function attempt(string $email, string $ip): void
    {
        $now = time();
        $this->db
            ->prepare('DELETE FROM auth_attempts WHERE attempted_at < ?')
            ->execute([$now - 900]);
        $identity = hash('sha256', self::email($email));
        $address = hash('sha256', $ip);
        // Count the attempt first so two requests arriving together both count.
        $this->db
            ->prepare('INSERT INTO auth_attempts (identity_key,ip_key,attempted_at) VALUES (?,?,?)')
            ->execute([$identity, $address, $now]);
        $query = $this->db->prepare(
            'SELECT COUNT(*) FROM auth_attempts WHERE identity_key=? AND attempted_at>=?',
        );
        $query->execute([$identity, $now - 900]);
        $identityCount = (int) $query->fetchColumn();
        $query = $this->db->prepare(
            'SELECT COUNT(*) FROM auth_attempts WHERE ip_key=? AND attempted_at>=?',
        );
        $query->execute([$address, $now - 900]);
        if ($identityCount > 10 || (int) $query->fetchColumn() > 30) {
            throw new InvalidArgumentException('auth_throttled');
        }
    }

    public function claimReservations(string $guestOwner, string $userOwner): void
    {
        $this->db
            ->prepare('UPDATE reservations SET owner_token=? WHERE owner_token=?')
            ->execute([$userOwner, $guestOwner]);
    }

    public function administratorEmails(): array
    {
        return $this->db
            ->query('SELECT u.email FROM users u JOIN admin_users a ON a.user_id=u.id')
            ->fetchAll(PDO::FETCH_COLUMN);
    }
}
