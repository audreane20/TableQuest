<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use InvalidArgumentException;

final class ProfileModel
{
    public function __construct(private PDO $db) {}
    public function cart(int $user): array
    {
        $query = $this->db->prepare(
            'SELECT game_id,quantity FROM cart_items WHERE user_id=? ORDER BY game_id',
        );
        $query->execute([$user]);
        return array_map('intval', $query->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    public function favorites(int $user): array
    {
        $query = $this->db->prepare(
            'SELECT game_id FROM favorites WHERE user_id=? ORDER BY game_id',
        );
        $query->execute([$user]);
        return array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);
    }

    private function locked(int $user, callable $action): void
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
                throw new InvalidArgumentException('login_required');
            }
            $action();
            if ($sqlite) {
                $this->db->exec('COMMIT');
            } else {
                $this->db->commit();
            }
        } catch (\Throwable $e) {
            if ($sqlite) {
                $this->db->exec('ROLLBACK');
            } else {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    public function changeCart(int $user, int $gameId, int $quantity, bool $add = false): void
    {
        $this->locked($user, function () use ($user, $gameId, $quantity, $add) {
            $game = Catalog::games()[$gameId] ?? null;
            if ($quantity < 0 || ($add && $quantity === 0)) {
                throw new InvalidArgumentException('invalid_cart');
            }
            $next = $quantity + ($add ? $this->cart($user)[$gameId] ?? 0 : 0);
            if ($next !== 0 && (!$game || $next > $game['stock'])) {
                throw new InvalidArgumentException('invalid_cart');
            }
            $this->db
                ->prepare('DELETE FROM cart_items WHERE user_id=? AND game_id=?')
                ->execute([$user, $gameId]);
            if ($next > 0) {
                $this->db
                    ->prepare('INSERT INTO cart_items (user_id,game_id,quantity) VALUES (?,?,?)')
                    ->execute([$user, $gameId, $next]);
            }
            $this->db->prepare('DELETE FROM checkout_holds WHERE user_id=?')->execute([$user]);
        });
    }

    public function toggleFavorite(int $user, int $gameId): void
    {
        if (!isset(Catalog::games()[$gameId])) {
            throw new InvalidArgumentException('invalid_cart');
        }
        $this->locked($user, function () use ($user, $gameId) {
            if (isset($this->favorites($user)[$gameId])) {
                $this->db
                    ->prepare('DELETE FROM favorites WHERE user_id=? AND game_id=?')
                    ->execute([$user, $gameId]);
            } else {
                $this->db
                    ->prepare('INSERT INTO favorites (user_id,game_id) VALUES (?,?)')
                    ->execute([$user, $gameId]);
            }
        });
    }

    public function importLegacy(int $user, array $cart, array $favorites): void
    {
        // Keep the larger cart quantity instead of adding the same items twice. Stay within stock.
        foreach ($cart as $id => $quantity) {
            $game = Catalog::games()[$id] ?? null;
            if ($game && $game['stock'] > 0) {
                $this->changeCart(
                    $user,
                    (int) $id,
                    min($game['stock'], max((int) $quantity, $this->cart($user)[$id] ?? 0)),
                );
            }
        }
        foreach ($favorites as $id => $saved) {
            if ($saved && isset(Catalog::games()[$id]) && !isset($this->favorites($user)[$id])) {
                $this->toggleFavorite($user, (int) $id);
            }
        }
    }
}
