<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

// Reads and saves games, including their available locations.
final class GameModel
{
    // Prices are CAD cents. Share these limits with the API and website editor.
    public const MAX_PRICE = 10000000;
    public const MAX_STOCK = 100000;

    public const DEFAULTS = [
        'name' => '',
        'price' => 0,
        'stock' => 0,
        'genre' => 'family',
        'players' => '2–4',
        'age' => 8,
        'duration' => '30',
        'publisher' => '',
        'languages' => 'EN / FR',
        'image' => '',
        'description_en' => '',
        'description_fr' => '',
        'contents_en' => '',
        'contents_fr' => '',
    ];
    // Use the ID so a game keeps the same decoration when the page refreshes.
    public static function decorate(array $game): array
    {
        $hash = hash('sha256', 'TableQuest game decoration:' . ($game['id'] ?? 0));
        $colors = ['sage', 'plum', 'ochre', 'rust'];
        $symbols = ['✦', '⬡', '☾', '↗'];
        $game['color'] = $colors[hexdec($hash[0]) % count($colors)];
        $game['symbol'] = $symbols[hexdec($hash[1]) % count($symbols)];
        return $game;
    }
    public static function hydrate(PDO $db, array $row): array
    {
        foreach (['id', 'price', 'stock', 'age', 'deleted'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        $query = $db->prepare(
            'SELECT location_id FROM game_locations WHERE game_id=? ORDER BY location_id',
        );
        $query->execute([$row['id']]);
        $row['locations'] = array_map('intval', $query->fetchAll(PDO::FETCH_COLUMN));
        if (($row['image'] ?? '') === '') {
            unset($row['image']);
        }
        return self::decorate($row);
    }
    // Load location links once instead of running another query for every game.
    public static function all(PDO $db, bool $includeDeleted = false): array
    {
        $games = [];
        $memberships = [];
        foreach (
            $db->query('SELECT game_id,location_id FROM game_locations ORDER BY location_id')
            as $link
        ) {
            $memberships[(int) $link['game_id']][] = (int) $link['location_id'];
        }
        foreach (
            $db->query(
                'SELECT * FROM games' .
                    ($includeDeleted ? '' : ' WHERE deleted=0') .
                    ' ORDER BY id',
            )
            as $row
        ) {
            foreach (['id', 'price', 'stock', 'age', 'deleted'] as $key) {
                $row[$key] = (int) $row[$key];
            }
            $row['locations'] = $memberships[$row['id']] ?? [];
            if ($row['image'] === '') {
                unset($row['image']);
            }
            $games[$row['id']] = self::decorate($row);
        }
        return $games;
    }
    public static function find(PDO $db, int $id, bool $lock = false): ?array
    {
        $query = $db->prepare(
            'SELECT * FROM games WHERE id=? AND deleted=0' .
                ($lock && $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                    ? ' FOR UPDATE'
                    : ''),
        );
        $query->execute([$id]);
        $row = $query->fetch(PDO::FETCH_ASSOC);
        return $row ? self::hydrate($db, $row) : null;
    }
    // Save the game and its locations together, or roll back both on failure.
    public static function save(PDO $db, ?int $id, array $game, bool $insertWithId = false): int
    {
        $startedTransaction = !$db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        try {
            $values = array_replace(self::DEFAULTS, array_intersect_key($game, self::DEFAULTS));
            $fields = array_keys($values);
            if ($id !== null && !$insertWithId) {
                $sql =
                    'UPDATE games SET ' .
                    implode(',', array_map(fn($key) => "`$key`=?", $fields)) .
                    ' WHERE id=?';
                $db->prepare($sql)->execute([...array_values($values), $id]);
            } else {
                if ($id !== null) {
                    $values = ['id' => $id] + $values;
                    $fields = array_keys($values);
                }
                $sql =
                    'INSERT INTO games (`' .
                    implode('`,`', $fields) .
                    '`) VALUES (' .
                    implode(',', array_fill(0, count($fields), '?')) .
                    ')';
                $db->prepare($sql)->execute(array_values($values));
                $id = $id ?? (int) $db->lastInsertId();
            }
            $db->prepare('DELETE FROM game_locations WHERE game_id=?')->execute([$id]);
            $insert = $db->prepare('INSERT INTO game_locations (game_id,location_id) VALUES (?,?)');
            $locations = array_values(array_unique(array_map('intval', $game['locations'] ?? [])));
            sort($locations);
            foreach ($locations as $location) {
                $insert->execute([$id, $location]);
            }
            if ($startedTransaction) {
                $db->commit();
            }
            return $id;
        } catch (\Throwable $error) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public static function collection(
        PDO $db,
        array $query,
        int $page,
        int $limit,
        string $sort,
        string $direction,
    ): array {
        if (
            !in_array($sort, ['id', 'name', 'priceCents', 'stock'], true) ||
            !in_array($direction, ['asc', 'desc'], true) ||
            $page < 1 ||
            $limit < 1 ||
            $limit > 50
        ) {
            throw new \InvalidArgumentException('Invalid collection settings');
        }
        $where = ['deleted=0'];
        $values = [];
        if (trim($query['name'] ?? '') !== '') {
            $where[] = "LOWER(name) LIKE ? ESCAPE '!'";
            $values[] =
                '%' .
                str_replace(
                    ['!', '%', '_'],
                    ['!!', '!%', '!_'],
                    mb_strtolower(trim($query['name'])),
                ) .
                '%';
        }
        if (($query['genre'] ?? '') !== '') {
            $where[] = 'genre=?';
            $values[] = $query['genre'];
        }
        $condition = implode(' AND ', $where);
        $sortColumn = [
            'id' => 'id',
            'name' => 'name',
            'priceCents' => 'price',
            'stock' => 'stock',
        ][$sort];
        $order = strtoupper($direction);
        $read = $db->prepare(
            'SELECT id,name,price,stock,genre FROM games WHERE ' .
                $condition .
                ' ORDER BY ' .
                $sortColumn .
                ' ' .
                $order .
                ',id ' .
                $order .
                ($query === [] ? '' : ' LIMIT ' . (int) $limit . ' OFFSET ' . ($page - 1) * $limit),
        );
        $read->execute($values);
        $rows = $read->fetchAll(PDO::FETCH_ASSOC);
        $count = $db->prepare('SELECT COUNT(*) FROM games WHERE ' . $condition);
        $count->execute($values);
        return ['rows' => $rows, 'total' => (int) $count->fetchColumn()];
    }

    public static function publicRows(PDO $db): array
    {
        return $db
            ->query('SELECT id,name,price,genre,stock FROM games WHERE deleted=0 ORDER BY id')
            ->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function updateStock(PDO $db, int $id, int $stock): void
    {
        $db->prepare('UPDATE games SET stock=? WHERE id=? AND deleted=0')->execute([$stock, $id]);
    }

    public static function updateImage(PDO $db, int $id, string $path): bool
    {
        $statement = $db->prepare('UPDATE games SET image=? WHERE id=? AND deleted=0');
        $statement->execute([$path, $id]);
        return $statement->rowCount() > 0;
    }

    // The website editor and API both use these game validation rules.
    public static function saveDetails(
        PDO $db,
        ?int $id,
        array $data,
        ?\Psr\Http\Message\UploadedFileInterface $image = null,
    ): int {
        $game = [];
        foreach (
            [
                'name',
                'players',
                'duration',
                'publisher',
                'languages',
                'description_en',
                'description_fr',
                'contents_en',
                'contents_fr',
            ]
            as $key
        ) {
            $game[$key] = trim($data[$key] ?? '');
            if (
                $game[$key] === '' ||
                mb_strlen($game[$key]) >
                    (str_starts_with($key, 'description') || str_starts_with($key, 'contents')
                        ? 4000
                        : 150)
            ) {
                throw new \InvalidArgumentException('admin_invalid');
            }
        }
        foreach (['price' => self::MAX_PRICE, 'stock' => self::MAX_STOCK, 'age' => 100] as $key => $max) {
            $value = filter_var($data[$key] ?? '', FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 0, 'max_range' => $max],
            ]);
            if ($value === false) {
                throw new \InvalidArgumentException('admin_invalid');
            }
            $game[$key] = $value;
        }
        $newGenre = trim($data['new_genre'] ?? '');
        $newGenreFr = trim($data['new_genre_fr'] ?? '') ?: $newGenre;
        if (mb_strlen($newGenre) > 80 || mb_strlen($newGenreFr) > 80) {
            throw new \InvalidArgumentException('admin_invalid');
        }
        if ($newGenre === '' && !isset(Catalog::genres()[$data['genre'] ?? ''])) {
            throw new \InvalidArgumentException('admin_invalid');
        }
        $game['genre'] = $data['genre'] ?? '';
        $game['locations'] = [];
        foreach (Catalog::locations() as $location) {
            if (($data['location_' . $location['id']] ?? '') === 'yes') {
                $game['locations'][] = $location['id'];
            }
        }
        if ($id) {
            $old = Catalog::games()[$id] ?? null;
            if (!$old) {
                throw new \InvalidArgumentException('not_found');
            }
            if (isset($old['image'])) {
                $game['image'] = $old['image'];
            }
        }
        $imagePath = \App\Service\GameImage::save($image);
        if ($imagePath) {
            $game['image'] = $imagePath;
        }
        $db->beginTransaction();
        try {
            if ($newGenre !== '') {
                // Readable, stable category words; suffixes distinguish slug collisions.
                $code = GenreModel::choose($db, $newGenre);
                $insert =
                    $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'
                        ? 'INSERT IGNORE'
                        : 'INSERT OR IGNORE';
                $db->prepare(
                    $insert . ' INTO genres (code,name_en,name_fr) VALUES (?,?,?)',
                )->execute([$code, $newGenre, $newGenreFr]);
                $game['genre'] = $code;
            }
            $id = GameModel::save($db, $id, $game);
            $db->commit();
            return $id;
        } catch (\Throwable $e) {
            $db->rollBack();
            if ($imagePath) {
                unlink(__DIR__ . '/../../public' . $imagePath);
            }
            throw $e;
        }
    }

    public static function remove(PDO $db, int $id): void
    {
        $startedTransaction = !$db->inTransaction();
        if ($startedTransaction) {
            $db->beginTransaction();
        }
        try {
            $db->prepare('UPDATE games SET deleted=1 WHERE id=?')->execute([$id]);
            $db->prepare('DELETE FROM cart_items WHERE game_id=?')->execute([$id]);
            $db->prepare('DELETE FROM favorites WHERE game_id=?')->execute([$id]);
            if ($startedTransaction) {
                $db->commit();
            }
        } catch (\Throwable $error) {
            if ($startedTransaction && $db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }
}
