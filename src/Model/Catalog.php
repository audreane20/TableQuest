<?php
declare(strict_types=1);

namespace App\Model;

final class Catalog
{
    private static ?\PDO $db = null;

    public static function useDatabase(\PDO $db): void
    {
        self::$db = $db;
    }

    public static function games(bool $availableOnly = false): array
    {
        if (!self::$db) {
            return self::samples();
        }
        $games = GameRepository::all(self::$db);
        if ($availableOnly) {
            $q = self::$db->prepare(
                'SELECT game_id,SUM(quantity) AS held FROM checkout_holds WHERE expires_at>? AND user_id<>? GROUP BY game_id',
            );
            $q->execute([time(), (int) ($_SESSION['user_id'] ?? 0)]);
            foreach ($q as $row) {
                if (isset($games[$row['game_id']])) {
                    $games[$row['game_id']]['stock'] = max(
                        0,
                        $games[$row['game_id']]['stock'] - (int) $row['held'],
                    );
                }
            }
        }
        return $games;
    }

    public static function genres(): array
    {
        $genres = [];
        if (!self::$db) {
            return [
                'strategy' => ['name_en' => 'Strategy', 'name_fr' => 'Stratégie'],
                'family' => ['name_en' => 'Family', 'name_fr' => 'Famille'],
                'party' => ['name_en' => 'Party', 'name_fr' => 'Ambiance'],
            ];
        }
        foreach (
            self::$db->query('SELECT code,name_en,name_fr FROM genres ORDER BY name_en')
            as $row
        ) {
            $genres[$row['code']] = $row;
        }
        return $genres;
    }

    public static function seed(\PDO $db): int
    {
        if ((int) $db->query('SELECT COUNT(*) FROM games')->fetchColumn() > 0) {
            return 0;
        }
        $db->beginTransaction();
        try {
            foreach (self::samples() as $id => $game) {
                GameRepository::save($db, $id, $game, true);
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return count(self::samples());
    }

    public static function seedLocations(\PDO $db): int
    {
        if ((int) $db->query('SELECT COUNT(*) FROM locations')->fetchColumn() > 0) {
            return 0;
        }
        $saved = self::$db;
        self::$db = null;
        $locations = self::locations();
        self::$db = $saved;
        $db->beginTransaction();
        try {
            $insert = $db->prepare('INSERT INTO locations (id,data,deleted) VALUES (?,?,0)');
            foreach ($locations as $id => $location) {
                $insert->execute([
                    $id,
                    json_encode($location, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
            $db->commit();
        } catch (\Throwable $error) {
            $db->rollBack();
            throw $error;
        }
        return count($locations);
    }

    private static function samples(): array
    {
        return [
            1 => [
                'id' => 1,
                'name' => 'Catan',
                'price' => 5999,
                'genre' => 'strategy',
                'players' => '3–4',
                'age' => 10,
                'duration' => '60–120',
                'stock' => 12,
                'color' => 'ochre',
                'symbol' => '⬡',
                'publisher' => 'CATAN Studio',
                'languages' => 'EN / FR',
                'locations' => [1, 2],
                'description_en' =>
                    'Trade, build, and settle an island where every roll changes the story.',
                'description_fr' =>
                    'Échangez, construisez et colonisez une île où chaque lancer change l’histoire.',
                'contents_en' => 'Hexagonal tiles, wooden settlements, resource cards and dice.',
                'contents_fr' =>
                    'Tuiles hexagonales, colonies en bois, cartes de ressources et dés.',
            ],
            2 => [
                'id' => 2,
                'name' => 'Azul',
                'price' => 4499,
                'genre' => 'family',
                'players' => '2–4',
                'age' => 8,
                'duration' => '30–45',
                'stock' => 8,
                'color' => 'blue',
                'symbol' => '❖',
                'publisher' => 'Next Move Games',
                'languages' => 'EN / FR',
                'locations' => [1, 3],
                'description_en' =>
                    'A beautiful puzzle of colourful tiles and carefully planned patterns.',
                'description_fr' =>
                    'Un magnifique casse-tête de tuiles colorées et de motifs bien pensés.',
                'contents_en' =>
                    'Pattern boards, colourful tiles, scoring markers and a cloth bag.',
                'contents_fr' => 'Plateaux, tuiles colorées, marqueurs de score et sac en tissu.',
            ],
            3 => [
                'id' => 3,
                'name' => 'Wingspan',
                'price' => 7499,
                'genre' => 'strategy',
                'players' => '1–5',
                'age' => 10,
                'duration' => '40–70',
                'stock' => 5,
                'color' => 'sage',
                'symbol' => '✦',
                'publisher' => 'Stonemaier Games',
                'languages' => 'EN / FR',
                'locations' => [2, 3],
                'description_en' =>
                    'Invite birds into your wildlife preserve and discover delightful combinations.',
                'description_fr' =>
                    'Attirez des oiseaux dans votre réserve et découvrez des combinaisons surprenantes.',
                'contents_en' => 'Bird cards, habitat boards, eggs, food tokens and dice.',
                'contents_fr' =>
                    'Cartes d’oiseaux, plateaux d’habitats, œufs, jetons de nourriture et dés.',
            ],
            4 => [
                'id' => 4,
                'name' => 'Codenames',
                'price' => 2999,
                'genre' => 'party',
                'players' => '2–8+',
                'age' => 14,
                'duration' => '15',
                'stock' => 20,
                'color' => 'coral',
                'symbol' => '◎',
                'publisher' => 'Czech Games Edition',
                'languages' => 'EN / FR',
                'locations' => [1, 2, 3],
                'description_en' =>
                    'One word. A world of possibilities. Connect the clues with your team.',
                'description_fr' =>
                    'Un mot. Mille possibilités. Reliez les indices avec votre équipe.',
                'contents_en' => 'Word cards, agent cards, key cards and a timer.',
                'contents_fr' => 'Cartes de mots, cartes d’agents, cartes-clés et sablier.',
            ],
            5 => [
                'id' => 5,
                'name' => 'Dixit',
                'price' => 4999,
                'genre' => 'party',
                'players' => '3–6',
                'age' => 8,
                'duration' => '30',
                'stock' => 0,
                'color' => 'plum',
                'symbol' => '☾',
                'publisher' => 'Libellud',
                'languages' => 'EN / FR',
                'locations' => [1, 3],
                'description_en' =>
                    'Let dreamlike illustrations tell your story in this imaginative guessing game.',
                'description_fr' =>
                    'Laissez des illustrations oniriques raconter votre histoire dans ce jeu de devinettes.',
                'contents_en' =>
                    'Illustrated cards, voting tokens, wooden rabbits and a scoring board.',
                'contents_fr' =>
                    'Cartes illustrées, jetons de vote, lapins en bois et piste de score.',
            ],
            6 => [
                'id' => 6,
                'name' => 'Ticket to Ride',
                'price' => 6999,
                'genre' => 'family',
                'players' => '2–5',
                'age' => 8,
                'duration' => '30–60',
                'stock' => 9,
                'color' => 'rust',
                'symbol' => '↗',
                'publisher' => 'Days of Wonder',
                'languages' => 'EN / FR',
                'locations' => [2, 3],
                'description_en' =>
                    'Collect train cards and connect cities on a cross-country adventure.',
                'description_fr' =>
                    'Collectionnez des cartes de wagon et reliez des villes à travers le pays.',
                'contents_en' => 'Map board, train pieces, train cards and destination tickets.',
                'contents_fr' => 'Plateau, wagons, cartes de wagon et cartes de destination.',
            ],
        ];
    }

    public static function locations(): array
    {
        if (!self::$db) {
            return [
                1 => [
                    'id' => 1,
                    'name' => 'Le Plateau',
                    'area' => 'Montréal',
                    'address' => '1200, avenue du Plateau',
                    'color' => 'sage',
                    'patio' => true,
                    'accessible' => true,
                ],
                2 => [
                    'id' => 2,
                    'name' => 'Le Vieux-Port',
                    'area' => 'Montréal',
                    'address' => '240, rue du Quai',
                    'color' => 'ochre',
                    'patio' => true,
                    'accessible' => true,
                ],
                3 => [
                    'id' => 3,
                    'name' => 'Saint-Roch',
                    'area' => 'Québec',
                    'address' => '380, rue des Jeux',
                    'color' => 'coral',
                    'patio' => false,
                    'accessible' => true,
                ],
            ];
        }

        $locations = [];

        $statement = self::$db->query(
            'SELECT id, data
         FROM locations
         WHERE deleted = 0
         ORDER BY id',
        );

        foreach ($statement as $row) {
            $location = json_decode($row['data'], true, 512, JSON_THROW_ON_ERROR);

            $location['id'] = (int) $row['id'];

            $locations[$location['id']] = $location;
        }

        return $locations;
    }
}
