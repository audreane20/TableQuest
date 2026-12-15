<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use InvalidArgumentException;

final class AccountTokenModel
{
    public function __construct(private PDO $db) {}

    private function locked(int $user, callable $action): mixed
    {
        $sqlite = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($sqlite) {
            $this->db->exec('BEGIN IMMEDIATE');
        } else {
            $this->db->beginTransaction();
        }
        try {
            $query = $this->db->prepare(
                'SELECT id FROM users WHERE id=?' . ($sqlite ? '' : ' FOR UPDATE'),
            );
            $query->execute([$user]);
            if (!$query->fetchColumn()) {
                throw new InvalidArgumentException('email_invalid_link');
            }
            $query = $this->db->prepare('SELECT user_id FROM account_security WHERE user_id=?');
            $query->execute([$user]);
            if (!$query->fetchColumn()) {
                $this->db
                    ->prepare('INSERT INTO account_security(user_id) VALUES (?)')
                    ->execute([$user]);
            }
            $result = $action();
            if ($sqlite) {
                $this->db->exec('COMMIT');
            } else {
                $this->db->commit();
            }
            return $result;
        } catch (\Throwable $e) {
            if ($sqlite) {
                $this->db->exec('ROLLBACK');
            } else {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function userByEmail(string $email): ?array
    {
        $query = $this->db->prepare('SELECT id FROM users WHERE email=?');
        $query->execute([UserModel::email($email)]);
        $id = $query->fetchColumn();
        return $id ? (new UserModel($this->db))->find((int) $id) : null;
    }

    public function issue(int $user, string $purpose): string
    {
        if (!in_array($purpose, ['verify', 'reset'], true)) {
            throw new InvalidArgumentException('email_invalid_link');
        }
        return $this->locked($user, function () use ($user, $purpose) {
            $this->db
                ->prepare(
                    'DELETE FROM account_tokens WHERE (user_id=? AND purpose=?) OR expires_at<=?',
                )
                ->execute([$user, $purpose, time()]);
            $token = bin2hex(random_bytes(32));
            $this->db
                ->prepare(
                    'INSERT INTO account_tokens(token_hash,user_id,purpose,expires_at) VALUES (?,?,?,?)',
                )
                ->execute([
                    hash('sha256', $token),
                    $user,
                    $purpose,
                    time() + ($purpose === 'verify' ? 86400 : 1800),
                ]);
            return $token;
        });
    }

    public function revoke(string $token): void
    {
        $this->db
            ->prepare('DELETE FROM account_tokens WHERE token_hash=?')
            ->execute([hash('sha256', $token)]);
    }

    public function lookup(string $token, string $purpose): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            return null;
        }
        $query = $this->db->prepare(
            'SELECT user_id FROM account_tokens WHERE token_hash=? AND purpose=? AND expires_at>?',
        );
        $query->execute([hash('sha256', $token), $purpose, time()]);
        return $query->fetch() ?: null;
    }

    public function consume(
        string $token,
        string $purpose,
        string $password = '',
        string $confirmation = '',
    ): void {
        if ($purpose === 'reset') {
            if (!UserModel::validPassword($password)) {
                throw new InvalidArgumentException('auth_password_rule');
            }
            if ($password !== $confirmation) {
                throw new InvalidArgumentException('auth_password_mismatch');
            }
        }
        $record = $this->lookup($token, $purpose);
        if (!$record) {
            throw new InvalidArgumentException('email_invalid_link');
        }
        $newHash = $purpose === 'reset' ? password_hash($password, PASSWORD_DEFAULT) : null;
        $this->locked((int) $record['user_id'], function () use (
            $record,
            $token,
            $purpose,
            $newHash,
        ) {
            // Someone could have used the same link while we waited for the account lock.
            if (!$this->lookup($token, $purpose)) {
                throw new InvalidArgumentException('email_invalid_link');
            }
            if ($purpose === 'verify') {
                $this->db
                    ->prepare('UPDATE account_security SET verified_at=? WHERE user_id=?')
                    ->execute([gmdate('Y-m-d H:i:s'), $record['user_id']]);
            } else {
                $this->db
                    ->prepare('UPDATE users SET password_hash=? WHERE id=?')
                    ->execute([$newHash, $record['user_id']]);
                $this->db
                    ->prepare(
                        'UPDATE account_security SET session_version=session_version+1 WHERE user_id=?',
                    )
                    ->execute([$record['user_id']]);
            }
            $this->revoke($token);
        });
    }
}
