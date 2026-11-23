<?php
declare(strict_types=1);
namespace App\Service;

use PDO;

final class ReservationNotifier
{
    public function __construct(private PDO $db, private AccountMailer $mailer, private array $config) {}

    public function snapshot(int|string $reference): ?array
    {
        $query = $this->db->prepare('SELECT * FROM reservations WHERE ' . (is_int($reference) ? 'id' : 'confirmation') . '=?');
        $query->execute([$reference]);
        return $query->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // Called only after a successful committed action. Repeated cancellations/no-op edits send nothing.
    public function changed(?array $before, int|string $reference, string $language, bool $performedByAdmin = false): void
    {
        try {
            $row = $this->snapshot($reference);
            if (!$row || $row === $before || (!$before && $row['status'] !== 'Confirmed')) {
                return;
            }
            $event = !$before ? 'created' : ($row['status'] === 'Cancelled' ? 'cancelled' : 'edited');
            if ($event === 'cancelled' && $before['status'] === 'Cancelled') {
                return;
            }
            $language = $language === 'fr' ? 'fr' : 'en';
            $location = $this->db->prepare('SELECT name FROM locations WHERE id=?');
            $location->execute([$row['location_id']]);
            $notes = $row['requests'];
            $preference = $language === 'fr' ? 'Aucune préférence' : 'No preference';
            if (preg_match('/^Seating preference: (quiet|window|near games)(?:\n|$)/', $notes, $match)) {
                $labels = $language === 'fr'
                    ? ['quiet' => 'Table plus calme', 'window' => 'Près d’une fenêtre', 'near games' => 'Près des jeux']
                    : ['quiet' => 'Quieter table', 'window' => 'Near a window', 'near games' => 'Near the game library'];
                $preference = $labels[$match[1]];
                $notes = substr($notes, strlen($match[0]));
            }
            $params = [
                'first_name' => explode(' ', trim($row['name']))[0],
                'name' => $row['name'], 'email' => $row['email'], 'phone' => $row['phone'],
                'reservation_code' => $row['confirmation'], 'confirmation' => $row['confirmation'],
                'location' => $location->fetchColumn() ?: '', 'date' => $row['booking_date'],
                'time' => $row['booking_time'], 'guests' => (int) $row['guests'],
                'seating' => $row['seating'] === 'outdoor' ? ($language === 'fr' ? 'Terrasse' : 'Patio') : ($language === 'fr' ? 'Intérieur' : 'Inside'),
                'seating_preference' => $preference, 'reservation_notes' => $notes,
                'reservations_url' => rtrim($this->config['app_url'], '/') . '/reservations?lang=' . $language,
            ];
            $kind = 'reservation_' . $event . ($performedByAdmin ? '_admin' : '_client');
            $this->send($row['email'], $kind, $language, $params);
        } catch (\Throwable) {
            // A delivery failure must never turn a committed booking into an apparent failure.
            error_log('TableQuest reservation notification failed. Check private mail settings.');
        }
    }

    private function send(string $email, string $kind, string $language, array $params): void
    {
        if (!$this->mailer->ready()) { return; }
        if (($this->config['mail']['transport'] ?? '') === 'brevo') {
            $ok = $this->mailer->template($email, $kind, $language, $params);
        } else {
            $ok = $this->mailer->message($email, 'TableQuest ' . $kind . ' ' . $params['reservation_code'], implode("\n", [$params['name'], $params['location'], $params['date'], $params['time'], $params['reservations_url']]));
        }
        if (!$ok) { error_log('TableQuest reservation email was not accepted. Check private mail settings.'); }
    }
}
