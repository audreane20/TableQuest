<?php
declare(strict_types=1);

namespace App\Service;

use PDO;
use App\Model\OrderModel;

final class OrderNotifier
{
    public function __construct(
        private PDO $db,
        private AccountMailer $mailer,
        private array $config,
    ) {}
    public function dispatch(string $confirmation, bool $retry = false): void
    {
        $order = (new OrderModel($this->db))->find(null, $confirmation);
        if (!$order) {
            return;
        }
        $query = $this->db->prepare('SELECT * FROM order_notifications WHERE order_id=?');
        $query->execute([$order['id']]);
        foreach ($query->fetchAll(PDO::FETCH_ASSOC) as $job) {
            $allowed = $retry ? ['pending', 'failed', 'preview'] : ['pending'];
            if (!in_array($job['status'], $allowed, true)) {
                continue;
            }
            // Only the request that changes the status to sending should send this email.
            $claim = $this->db->prepare(
                "UPDATE order_notifications SET status='sending',attempts=attempts+1 WHERE id=? AND status=?",
            );
            $claim->execute([$job['id'], $job['status']]);
            if (!$claim->rowCount()) {
                continue;
            }
            // Someone might have lost admin access since the order was placed.
            if ($job['kind'] === 'admin') {
                $check = $this->db->prepare(
                    'SELECT u.email FROM users u INNER JOIN admin_users a ON a.user_id=u.id WHERE u.id=?',
                );
                $check->execute([$job['recipient_id']]);
                $email = $check->fetchColumn();
                if (!$email) {
                    $this->finish((int) $job['id'], 'skipped');
                    continue;
                }
            } else {
                $email = $job['email'];
            }
            $fr = $order['details']['language'] === 'fr';
            $subject = ($fr ? 'Commande ' : 'Order ') . $confirmation;
            $body =
                $job['kind'] === 'admin'
                    ? ($fr
                        ? "À préparer\n"
                        : "To fulfil\n")
                    : ($fr
                        ? "Confirmation de votre commande\n"
                        : "Your order confirmation\n");
            $details = $order['details'];
            $body .=
                $confirmation .
                "\n" .
                $details['name'] .
                "\n" .
                $details['email'] .
                "\n" .
                $details['phone'] .
                "\n" .
                $details['address'] .
                ' ' .
                $details['apartment'] .
                "\n" .
                $details['city'] .
                ', ' .
                $details['province'] .
                ' ' .
                $details['postal'] .
                "\nCanada\n" .
                $details['method'] .
                "\n" .
                $details['comments'] .
                "\n\n";
            foreach ($order['items'] as $item) {
                $body .=
                    $item['quantity'] .
                    ' x ' .
                    $item['name'] .
                    ' - ' .
                    number_format($item['unit_price'] / 100, 2) .
                    ' CAD' .
                    "\n";
            }
            $dictionary = require __DIR__ . '/../translations/' . ($fr ? 'fr' : 'en') . '.php';
            foreach (
                [
                    'subtotal' => 'subtotal',
                    'discount' => 'checkout_discount',
                    'shipping' => 'checkout_shipping',
                    'gst' => 'checkout_gst',
                    'qst' => 'checkout_qst',
                    'total' => 'checkout_total',
                ]
                as $field => $label
            ) {
                $body .=
                    $dictionary[$label] . ': ' . number_format($order[$field] / 100, 2) . " CAD\n";
            }
            $body .=
                "\n" .
                rtrim($this->config['app_url'], '/') .
                ($job['kind'] === 'admin' ? '/admin/orders/' : '/orders/') .
                $confirmation;
            try {
                $sent =
                    $this->config['mail']['transport'] === 'brevo'
                        ? $this->mailer->template(
                            (string) $email,
                            $job['kind'] === 'admin' ? 'order_admin' : 'order_customer',
                            $fr ? 'fr' : 'en',
                            self::parameters(
                                $order,
                                $job['kind'] === 'admin',
                                $this->config['app_url'],
                            ),
                        )
                        : $this->mailer->deliver((string) $email, $subject, $body);
            } catch (\Throwable) {
                $sent = false;
            }
            $this->finish(
                (int) $job['id'],
                $sent
                    ? ($this->config['mail']['transport'] === 'file'
                        ? 'preview'
                        : 'sent')
                    : 'failed',
            );
        }
    }

    private function finish(int $id, string $status): void
    {
        $this->db
            ->prepare('UPDATE order_notifications SET status=? WHERE id=?')
            ->execute([$status, $id]);
    }

    public static function parameters(array $order, bool $admin, string $base): array
    {
        $details = $order['details'];
        $fr = $details['language'] === 'fr';
        $params = array_intersect_key(
            $details,
            array_flip([
                'name',
                'email',
                'phone',
                'address',
                'apartment',
                'city',
                'province',
                'postal',
                'comments',
            ]),
        );
        $params['confirmation'] = $order['confirmation'];
        $params['created_at'] = $order['created_at'];
        $statuses = [
            'Processing' => 'En traitement',
            'Shipped' => 'Expédiée',
            'Delivered' => 'Livrée',
            'Ready' => 'Prête',
            'Completed' => 'Terminée',
        ];
        $params['status'] = $fr
            ? $statuses[$order['status']] ?? $order['status']
            : $order['status'];
        $params['method'] =
            $details['method'] === 'pickup'
                ? ($fr
                    ? 'Cueillette'
                    : 'Pickup')
                : ($fr
                    ? 'Livraison'
                    : 'Delivery');
        $params['order_url'] =
            rtrim($base, '/') . ($admin ? '/admin/orders/' : '/orders/') . $order['confirmation'];
        $format = static fn($cents) => number_format(
            (int) $cents / 100,
            2,
            $fr ? ',' : '.',
            $fr ? ' ' : ',',
        );
        $params['items'] = [];
        foreach ($order['items'] as $item) {
            $entry = ['name' => $item['name'], 'quantity' => (int) $item['quantity']];
            if (!$admin) {
                $entry['unit_price'] = $format($item['unit_price']);
            }
            $params['items'][] = $entry;
        }
        if (!$admin) {
            foreach (['subtotal', 'discount', 'shipping', 'gst', 'qst', 'total'] as $field) {
                $params[$field] = $format($order[$field]);
            }
        }
        return $params;
    }
}
