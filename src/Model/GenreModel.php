<?php
declare(strict_types=1);

namespace App\Model;

use PDO;

final class GenreModel
{
    public static function choose(PDO $db, string $name, ?string $ignoredCode = null): string
    {
        $genres = [];
        foreach ($db->query('SELECT code,name_en,name_fr FROM genres ORDER BY code') as $genre) {
            if ($genre['code'] === $ignoredCode) {
                continue;
            }
            if (mb_strtolower(trim($genre['name_en'])) === mb_strtolower(trim($name))) {
                return $genre['code'];
            }
            $genres[$genre['code']] = $genre;
        }
        // Turn the category name into a readable code, such as classic-card-games.
        $ascii = function_exists('iconv')
            ? iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $name)
            : $name;
        $base = trim(
            preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii === false ? $name : $ascii)),
            '-',
        );
        $base = rtrim(substr($base ?: 'category', 0, 54), '-');
        // Different names can produce the same code; add a number when needed.
        $candidate = $base;
        $number = 2;
        while (isset($genres[$candidate])) {
            // Different names can produce the same code; add a number when needed.
            $candidate = $base . '-' . $number++;
        }
        return $candidate;
    }

    public static function migrate(PDO $db): array
    {
        $changes = [];
        $db->beginTransaction();
        try {
            $genres = $db
                ->query('SELECT code,name_en,name_fr FROM genres ORDER BY code')
                ->fetchAll(PDO::FETCH_ASSOC);
            foreach ($genres as $genre) {
                $oldCode = $genre['code'];
                if (!preg_match('/^genre-[a-f0-9]{40}$/D', $oldCode)) {
                    continue;
                }
                $newCode = self::choose($db, $genre['name_en'], $oldCode);
                // Never discard a distinct translated category when labels collide.
                $categoryQuery = $db->prepare('SELECT name_en,name_fr FROM genres WHERE code=?');
                $categoryQuery->execute([$newCode]);
                $existing = $categoryQuery->fetch(PDO::FETCH_ASSOC);
                if (
                    $existing &&
                    ($existing['name_en'] !== $genre['name_en'] ||
                        $existing['name_fr'] !== $genre['name_fr'])
                ) {
                    $base = rtrim(substr($newCode, 0, 54), '-');
                    $number = 2;
                    do {
                        $newCode = $base . '-' . $number++;
                        $categoryQuery->execute([$newCode]);
                    } while ($categoryQuery->fetch());
                    $existing = false;
                }
                if (!$existing) {
                    $db->prepare('INSERT INTO genres(code,name_en,name_fr) VALUES(?,?,?)')->execute(
                        [$newCode, $genre['name_en'], $genre['name_fr']],
                    );
                }
                $db->prepare('UPDATE games SET genre=? WHERE genre=?')->execute([
                    $newCode,
                    $oldCode,
                ]);
                $db->prepare('DELETE FROM genres WHERE code=?')->execute([$oldCode]);
                $changes[$oldCode] = $newCode;
            }
            $db->commit();
            return $changes;
        } catch (\Throwable $error) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $error;
        }
    }

    public static function codes(PDO $db): array
    {
        return $db->query('SELECT code FROM genres')->fetchAll(PDO::FETCH_COLUMN);
    }

    public static function all(PDO $db): array
    {
        $genres = [];
        foreach ($db->query('SELECT code,name_en,name_fr FROM genres ORDER BY name_en') as $row) {
            $genres[$row['code']] = $row;
        }
        return $genres;
    }
}
