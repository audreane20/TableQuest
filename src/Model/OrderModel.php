<?php
declare(strict_types=1);

namespace App\Model;

use PDO;
use InvalidArgumentException;

final class OrderModel
{
    public function __construct(private PDO $db) {}

    public function holdExpiry(int $user): int
    {
        $q = $this->db->prepare('SELECT MIN(expires_at) FROM checkout_holds WHERE user_id=?');
        $q->execute([$user]);
        return (int) $q->fetchColumn();
    }

    public function clearExpiredHolds(int $user): void
    {
        $this->db
            ->prepare('DELETE FROM checkout_holds WHERE user_id=? AND expires_at<=?')
            ->execute([$user, time()]);
    }

    public function beginCheckout(int $user): int
    {
        $sqlite = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($sqlite) {
            $this->db->exec('BEGIN IMMEDIATE');
        } else {
            $this->db->beginTransaction();
        }
        try {
            $q = $this->db->prepare(
                'SELECT id FROM users WHERE id=?' . ($sqlite ? '' : ' FOR UPDATE'),
            );
            $q->execute([$user]);
            if (!$q->fetchColumn()) {
                throw new InvalidArgumentException('login_required');
            }
            $expiry = $this->holdExpiry($user);
            if ($expiry && $expiry <= time()) {
                $this->db->prepare('DELETE FROM checkout_holds WHERE user_id=?')->execute([$user]);
                if ($sqlite) {
                    $this->db->exec('COMMIT');
                } else {
                    $this->db->commit();
                }
                throw new InvalidArgumentException('checkout_expired');
            }
            $quote = $this->quote($user, ['method' => 'pickup', 'promo' => ''], true);
            // Start the 15 minutes once. Refreshing checkout keeps the original expiry time.
            $expiry = $expiry ?: time() + 900;
            $this->db->prepare('DELETE FROM checkout_holds WHERE user_id=?')->execute([$user]);
            $insert = $this->db->prepare(
                'INSERT INTO checkout_holds (user_id,game_id,quantity,expires_at) VALUES (?,?,?,?)',
            );
            foreach ($quote['items'] as $item) {
                $insert->execute([$user, $item['game_id'], $item['quantity'], $expiry]);
            }
            if ($sqlite) {
                $this->db->exec('COMMIT');
            } else {
                $this->db->commit();
            }
            return $expiry;
        } catch (\Throwable $e) {
            // The expired hold was already cleared and committed above.
            if ($e instanceof InvalidArgumentException && $e->getMessage() === 'checkout_expired') {
                throw $e;
            }
            if ($sqlite) {
                $this->db->exec('ROLLBACK');
            } else {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function otherHolds(int $user, int $game, bool $lock): int
    {
        $query = $this->db->prepare(
            'SELECT quantity FROM checkout_holds WHERE game_id=? AND user_id<>? AND expires_at>?' .
                ($lock && $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? ' FOR UPDATE'
                    : ''),
        );
        $query->execute([$game, $user, time()]);
        return array_sum($query->fetchAll(PDO::FETCH_COLUMN));
    }

    public function validate(array $input): array
    {
        $data = [];
        foreach (
            [
                'name' => 100,
                'email' => 254,
                'phone' => 30,
                'address' => 200,
                'apartment' => 50,
                'city' => 100,
                'province' => 100,
                'postal' => 10,
                'comments' => 1000,
                'method' => 20,
                'promo' => 20,
            ]
            as $key => $max
        ) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || mb_strlen(trim($value)) > $max) {
                throw new InvalidArgumentException('checkout_invalid');
            }
            $data[$key] = trim($value);
        }
        foreach (['name', 'email', 'phone', 'address', 'city', 'province', 'postal'] as $key) {
            if ($data[$key] === '') {
                throw new InvalidArgumentException('checkout_invalid');
            }
        }
        $digits = preg_replace('/\D/', '', $data['phone']);
        if (
            !filter_var($data['email'], FILTER_VALIDATE_EMAIL) ||
            !preg_match('/^[+0-9(). -]{7,30}$/D', $data['phone']) ||
            strlen($digits) < 7 ||
            strlen($digits) > 15
        ) {
            throw new InvalidArgumentException('checkout_invalid');
        }
        $data['postal'] = strtoupper($data['postal']);
        if (
            !preg_match(
                '/^[GHJ][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]$/D',
                $data['postal'],
            )
        ) {
            throw new InvalidArgumentException('checkout_invalid');
        }
        if (!in_array($data['method'], ['pickup', 'delivery'], true)) {
            throw new InvalidArgumentException('checkout_invalid');
        }
        $data['promo'] = strtoupper($data['promo']);
        if (!in_array($data['promo'], ['', 'TABLE10'], true)) {
            throw new InvalidArgumentException('checkout_promo_error');
        }
        $data['country'] = 'CA';
        if (mb_strtoupper($data['province']) !== 'QC') {
            throw new InvalidArgumentException('checkout_quebec');
        }
        $data['place_id'] = is_string($input['place_id'] ?? null) ? $input['place_id'] : '';
        $data['billing_same'] = ($input['billing_same'] ?? '') === '1' ? '1' : '0';
        foreach (['address', 'city', 'province', 'postal', 'place_id', 'apartment'] as $key) {
            $value =
                $data['billing_same'] === '1' ? $data[$key] ?? '' : $input['billing_' . $key] ?? '';
            if (
                !is_string($value) ||
                strlen($value) > 255 ||
                (!in_array($key, ['apartment', 'place_id'], true) && trim($value) === '')
            ) {
                throw new InvalidArgumentException('checkout_invalid');
            }
            $data['billing_' . $key] = trim($value);
        }
        $data['billing_province'] = strtoupper($data['billing_province']);
        $data['billing_postal'] = strtoupper($data['billing_postal']);
        if (
            !in_array(
                $data['billing_province'],
                ['AB', 'BC', 'MB', 'NB', 'NL', 'NS', 'NT', 'NU', 'ON', 'PE', 'QC', 'SK', 'YT'],
                true,
            ) ||
            !preg_match(
                '/^[ABCEGHJ-NPRSTVXY][0-9][ABCEGHJ-NPRSTV-Z] ?[0-9][ABCEGHJ-NPRSTV-Z][0-9]$/D',
                $data['billing_postal'],
            )
        ) {
            throw new InvalidArgumentException('checkout_invalid');
        }
        $data['language'] = ($input['language'] ?? '') === 'fr' ? 'fr' : 'en';
        return $data;
    }

    public function quote(int $user, array $data, bool $lock = false): array
    {
        $cart = $this->db->prepare(
            'SELECT game_id,quantity FROM cart_items WHERE user_id=? ORDER BY game_id',
        );
        $cart->execute([$user]);
        $items = [];
        $subtotal = 0;
        $gameQuery = $this->db->prepare(
            'SELECT name,price,stock FROM games WHERE id=? AND deleted=0' .
                ($lock && $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? ' FOR UPDATE'
                    : ''),
        );
        foreach ($cart->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $gameQuery->execute([$row['game_id']]);
            $game = $gameQuery->fetch(PDO::FETCH_ASSOC);
            if ($game === false) {
                throw new InvalidArgumentException('checkout_stock');
            }
            $quantity = (int) $row['quantity'];
            if (
                $quantity < 1 ||
                $quantity >
                    (int) $game['stock'] - $this->otherHolds($user, (int) $row['game_id'], $lock)
            ) {
                throw new InvalidArgumentException('checkout_stock');
            }
            $price = (int) $game['price'];
            if ($price < 0 || $price > 10000000 || $quantity > 100000) {
                throw new InvalidArgumentException('checkout_stock');
            }
            $items[] = [
                'game_id' => (int) $row['game_id'],
                'name' => $game['name'],
                'unit_price' => $price,
                'quantity' => $quantity,
            ];
            $subtotal += $price * $quantity;
        }
        if (!$items) {
            throw new InvalidArgumentException('checkout_empty');
        }
        if ($subtotal > 100000000) {
            throw new InvalidArgumentException('checkout_limit');
        }
        // Work in cents and round each tax to the nearest cent.
        $discount = $data['promo'] === 'TABLE10' ? intdiv($subtotal + 5, 10) : 0;
        $shipping = $data['method'] === 'delivery' ? 995 : 0;
        $taxable = $subtotal - $discount + $shipping;
        $gst = intdiv($taxable * 5000 + 50000, 100000);
        $qst = intdiv($taxable * 9975 + 50000, 100000);
        $tax = $gst + $qst;
        $total = $subtotal - $discount + $shipping + $tax;
        $quote = compact('items', 'subtotal', 'discount', 'shipping', 'gst', 'qst', 'tax', 'total');
        $quote['fingerprint'] = hash('sha256', json_encode($quote, JSON_THROW_ON_ERROR));
        return $quote;
    }

    public function place(
        int $user,
        array $input,
        string $token,
        string $fingerprint,
        bool $requireHold = false,
    ): string {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                return $this->placeOnce($user, $input, $token, $fingerprint, $requireHold);
            } catch (\PDOException $e) {
                $retryable =
                    $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' &&
                    in_array((int) ($e->errorInfo[1] ?? 0), [1020, 1205, 1213], true);
                if (!$retryable || $attempt === 3 || $this->db->inTransaction()) {
                    throw $e;
                }
                // Keep the same token and cart fingerprint on a retry so we can spot changes since review.
                usleep(20000 * $attempt);
            }
        }
        throw new \LogicException('Checkout retry loop ended unexpectedly.');
    }

    private function placeOnce(
        int $user,
        array $input,
        string $token,
        string $fingerprint,
        bool $requireHold,
    ): string {
        $data = $this->validate($input);
        if (!preg_match('/^[a-f0-9]{64}$/D', $token)) {
            throw new InvalidArgumentException('security_error');
        }
        $sqlite = $this->db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
        if ($sqlite) {
            $this->db->exec('BEGIN IMMEDIATE');
        } else {
            $this->db->beginTransaction();
        }
        try {
            $userQuery = $this->db->prepare(
                'SELECT id FROM users WHERE id=?' . ($sqlite ? '' : ' FOR UPDATE'),
            );
            $userQuery->execute([$user]);
            if (!$userQuery->fetchColumn()) {
                throw new InvalidArgumentException('login_required');
            }
            // If Confirm was clicked twice, return the first order number.
            $existing = $this->db->prepare(
                'SELECT confirmation FROM orders WHERE user_id=? AND checkout_token=?',
            );
            $existing->execute([$user, $token]);
            if ($confirmation = $existing->fetchColumn()) {
                if ($sqlite) {
                    $this->db->exec('COMMIT');
                } else {
                    $this->db->commit();
                }
                return $confirmation;
            }
            if ($requireHold && $this->holdExpiry($user) <= time()) {
                throw new InvalidArgumentException('checkout_expired');
            }
            // Recalculate the cart in case a price or quantity changed after the review step.
            $quote = $this->quote($user, $data, true);
            if (!hash_equals($quote['fingerprint'], $fingerprint)) {
                throw new InvalidArgumentException('checkout_changed');
            }
            $confirmation = 'TQ-' . strtoupper(bin2hex(random_bytes(8)));
            $this->db
                ->prepare(
                    "INSERT INTO orders (user_id,confirmation,checkout_token,contact_name,contact_email,contact_phone,contact_address,contact_apartment,contact_city,contact_province,contact_postal,contact_comments,contact_method,contact_promo,contact_country,contact_place_id,contact_billing_same,contact_billing_address,contact_billing_city,contact_billing_province,contact_billing_postal,contact_billing_place_id,contact_billing_apartment,contact_language,subtotal,discount,shipping,tax,total,gst,qst,status) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'Processing')",
                )
                ->execute([
                    $user,
                    $confirmation,
                    $token,
                    ...PayloadSchema::values($data, PayloadSchema::ORDER),
                    $quote['subtotal'],
                    $quote['discount'],
                    $quote['shipping'],
                    $quote['tax'],
                    $quote['total'],
                    $quote['gst'],
                    $quote['qst'],
                ]);
            $id = (int) $this->db->lastInsertId();
            $notification = $this->db->prepare(
                'INSERT INTO order_notifications (order_id,recipient_id,kind,email) VALUES (?,?,?,?)',
            );
            $notification->execute([$id, $user, 'customer', $data['email']]);
            foreach (
                $this->db
                    ->query(
                        'SELECT u.id,u.email FROM users u INNER JOIN admin_users a ON a.user_id=u.id',
                    )
                    ->fetchAll(PDO::FETCH_ASSOC)
                as $admin
            ) {
                $notification->execute([$id, $admin['id'], 'admin', $admin['email']]);
            }
            // Read the latest stock under the lock, even if the transaction saw an older value earlier.
            $read = $this->db->prepare(
                'SELECT name,price,stock FROM games WHERE id=?' . ($sqlite ? '' : ' FOR UPDATE'),
            );
            $update = $this->db->prepare('UPDATE games SET stock=? WHERE id=?');
            $insert = $this->db->prepare(
                'INSERT INTO order_items (order_id,game_id,name,unit_price,quantity) VALUES (?,?,?,?,?)',
            );
            foreach ($quote['items'] as $item) {
                $read->execute([$item['game_id']]);
                $game = $read->fetch(PDO::FETCH_ASSOC);
                if ((int) $game['stock'] < $item['quantity']) {
                    throw new InvalidArgumentException('checkout_stock');
                }
                $game['stock'] -= $item['quantity'];
                $update->execute([$game['stock'], $item['game_id']]);
                $insert->execute([
                    $id,
                    $item['game_id'],
                    $item['name'],
                    $item['unit_price'],
                    $item['quantity'],
                ]);
            }
            $this->db->prepare('DELETE FROM cart_items WHERE user_id=?')->execute([$user]);
            $this->db->prepare('DELETE FROM checkout_holds WHERE user_id=?')->execute([$user]);
            if ($sqlite) {
                $this->db->exec('COMMIT');
            } else {
                $this->db->commit();
            }
            return $confirmation;
        } catch (\Throwable $e) {
            try {
                if ($sqlite) {
                    // SQLite started with BEGIN IMMEDIATE, so it also needs a manual rollback.
                    $this->db->exec('ROLLBACK');
                } elseif ($this->db->inTransaction()) {
                    $this->db->rollBack();
                }
            } catch (\Throwable) {
                // Keep the first error if the database already rolled back.
            }
            throw $e;
        }
    }

    public function history(?int $user): array
    {
        $query = $this->db->prepare(
            'SELECT confirmation,status,total,created_at FROM orders' .
                ($user === null ? '' : ' WHERE user_id=?') .
                ' ORDER BY id DESC LIMIT 200',
        );
        $query->execute($user === null ? [] : [$user]);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    public function adminHistory(): array
    {
        $orders = $this->db
            ->query(
                'SELECT id,confirmation,status,created_at,contact_name,contact_email,contact_phone,contact_address,contact_apartment,contact_city,contact_province,contact_postal,contact_comments,contact_method,contact_promo,contact_country,contact_place_id,contact_billing_same,contact_billing_address,contact_billing_city,contact_billing_province,contact_billing_postal,contact_billing_place_id,contact_billing_apartment,contact_language,tracking,updated_at FROM orders ORDER BY id DESC LIMIT 200',
            )
            ->fetchAll(PDO::FETCH_ASSOC);
        if (!$orders) {
            return [];
        }
        $ids = array_column($orders, 'id');
        $query = $this->db->prepare(
            'SELECT order_id,name,quantity FROM order_items WHERE order_id IN (' .
                implode(',', array_fill(0, count($ids), '?')) .
                ') ORDER BY game_id',
        );
        $query->execute($ids);
        $items = [];
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $items[$item['order_id']][] = $item;
        }
        foreach ($orders as &$order) {
            $order = self::withDetails($order);
            $order['items'] = $items[$order['id']] ?? [];
        }
        return $orders;
    }

    private static function withDetails(array $order): array
    {
        $order['details'] = PayloadSchema::unpack($order, PayloadSchema::ORDER, 'contact_');
        foreach (PayloadSchema::ORDER as $field => $type) {
            unset($order['contact_' . $field]);
        }
        return $order;
    }

    public function adminOverview(): array
    {
        return (new AdminModel($this->db))->overview();
    }

    public function track(string $confirmation, string $status, string $tracking): void
    {
        $order = $this->find(null, $confirmation);
        if (!$order) {
            throw new InvalidArgumentException('not_found');
        }
        $allowed =
            $order['details']['method'] === 'delivery'
                ? ['Processing', 'Shipped', 'Delivered']
                : ['Processing', 'Ready', 'Completed'];
        if (
            !in_array($status, $allowed, true) ||
            strlen($tracking) > 100 ||
            ($tracking !== '' && !preg_match('/^[A-Za-z0-9 -]+$/D', $tracking))
        ) {
            throw new InvalidArgumentException('tracking_invalid');
        }
        if (
            $order['details']['method'] === 'delivery' &&
            $status !== 'Processing' &&
            $tracking === ''
        ) {
            $tracking = $confirmation;
        }
        $this->db
            ->prepare('UPDATE orders SET status=?,tracking=?,updated_at=? WHERE id=?')
            ->execute([$status, $tracking, date('Y-m-d H:i:s'), $order['id']]);
    }

    public function find(?int $user, string $confirmation): ?array
    {
        $query = $this->db->prepare(
            'SELECT * FROM orders WHERE confirmation=?' . ($user === null ? '' : ' AND user_id=?'),
        );
        $query->execute($user === null ? [$confirmation] : [$confirmation, $user]);
        $order = $query->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            return null;
        }
        $order = self::withDetails($order);
        $query = $this->db->prepare(
            'SELECT game_id,name,unit_price,quantity FROM order_items WHERE order_id=? ORDER BY game_id',
        );
        $query->execute([$order['id']]);
        $order['items'] = $query->fetchAll(PDO::FETCH_ASSOC);
        $query = $this->db->prepare(
            'SELECT kind,status FROM order_notifications WHERE order_id=? ORDER BY id',
        );
        $query->execute([$order['id']]);
        $order['notifications'] = $query->fetchAll(PDO::FETCH_ASSOC);
        return $order;
    }
}
