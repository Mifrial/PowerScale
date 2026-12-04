<?php

declare(strict_types=1);

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['commit', 'dry-run', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/scene-furniture-heights.php [--dry-run|--commit]\n");
    exit(0);
}

$commit = isset($options['commit']);

/**
 * Старые пресеты высот мебели и их стоячие поверхности.
 *
 * Меняем только элементы, у которых высота совпадает со старым пресетом:
 * выставленную вручную высоту трогать нельзя.
 *
 * @return array<string, array{0: int, 1: int}> Код → [старая высота, новая].
 */
function furnitureHeights(): array
{
    return [
        'bed' => [48, 24],
        'table' => [51, 32],
        'desk' => [58, 32],
        'chair' => [58, 20],
        'armchair' => [58, 22],
        'sofa' => [62, 22],
        'stool' => [52, 20],
        'bench' => [58, 20],
        'chest' => [45, 30],
        'barrel' => [58, 38],
    ];
}

$config = require dirname(__DIR__) . '/config/local.php';
$db = $config['db'];
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $db['host'], $db['port'], $db['database'], $db['charset']),
    $db['username'],
    $db['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$map = furnitureHeights();
$stats = [
    'checked' => 0,
    'changed' => 0,
    'skipped' => 0,
    'by_kind' => [],
    'examples' => [],
];
$updates = [];
foreach (['scene_element', 'game_scene_element'] as $table) {
    $rows = $pdo->query("SELECT id, board_id, props FROM `{$table}` WHERE kind IN ('obstacle', 'decor')");
    foreach ($rows as $row) {
        ++$stats['checked'];
        $props = json_decode((string) $row['props'], true);
        if (!is_array($props)) {
            ++$stats['skipped'];
            continue;
        }

        $kind = $props['kind'] ?? null;
        if (!is_string($kind) || !isset($map[$kind])) {
            ++$stats['skipped'];
            continue;
        }

        [$old, $new] = $map[$kind];
        if ((int) ($props['height'] ?? -1) !== $old) {
            ++$stats['skipped'];
            continue;
        }

        $updates[] = [
            'table' => $table,
            'id' => (int) $row['id'],
            'board_id' => (int) $row['board_id'],
            'height' => $new,
        ];
        ++$stats['changed'];
        $stats['by_kind'][$kind] = ($stats['by_kind'][$kind] ?? 0) + 1;
        if (count($stats['examples']) < 10) {
            $stats['examples'][] = $table . '#' . $row['id'] . ': ' . $kind . ' ' . $old . ' → ' . $new;
        }
    }
}

fwrite(STDOUT, json_encode([
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if (!$commit) {
    fwrite(STDOUT, "Dry-run: закройте --commit, чтобы записать высоты.\n");
    exit(0);
}

if ($updates === []) {
    fwrite(STDOUT, "Нечего менять.\n");
    exit(0);
}

$pdo->beginTransaction();
try {
    foreach (['scene_element', 'game_scene_element'] as $table) {
        $stmt = $pdo->prepare(
            "UPDATE `{$table}` SET props = JSON_SET(props, '$.height', CAST(:height AS UNSIGNED)) WHERE id = :id",
        );
        foreach ($updates as $update) {
            if ($update['table'] !== $table) {
                continue;
            }
            $stmt->bindValue('height', $update['height'], PDO::PARAM_INT);
            $stmt->bindValue('id', $update['id'], PDO::PARAM_INT);
            $stmt->execute();
        }
    }

    $locationBoards = [];
    $sceneBoards = [];
    foreach ($updates as $update) {
        if ($update['table'] === 'scene_element') {
            $locationBoards[] = $update['board_id'];
        } else {
            $sceneBoards[] = $update['board_id'];
        }
    }

    $locationIds = [];
    if ($locationBoards !== []) {
        $placeholders = implode(',', array_fill(0, count($locationBoards), '?'));
        $stmt = $pdo->prepare("SELECT DISTINCT location_id FROM scene_board WHERE id IN ({$placeholders})");
        $stmt->execute($locationBoards);
        $locationIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
    $sceneIds = [];
    if ($sceneBoards !== []) {
        $placeholders = implode(',', array_fill(0, count($sceneBoards), '?'));
        $stmt = $pdo->prepare("SELECT DISTINCT scene_id FROM game_scene_board WHERE id IN ({$placeholders})");
        $stmt->execute($sceneBoards);
        $sceneIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    $locationVersion = $pdo->prepare('UPDATE scene_location SET version = version + 1, updated_at = UNIX_TIMESTAMP() WHERE id = :id');
    foreach ($locationIds as $id) {
        $locationVersion->execute(['id' => $id]);
    }
    $sceneVersion = $pdo->prepare('UPDATE game_scene SET geometry_version = geometry_version + 1, updated_at = UNIX_TIMESTAMP() WHERE id = :id');
    foreach ($sceneIds as $id) {
        $sceneVersion->execute(['id' => $id]);
    }

    $pdo->commit();
} catch (Throwable $exception) {
    $pdo->rollBack();
    fwrite(STDERR, 'Миграция отменена: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'Высоты мебели обновлены: ' . $stats['changed'] . PHP_EOL);
fwrite(STDOUT, 'Локаций: ' . count($locationIds) . ', игровых сцен: ' . count($sceneIds) . PHP_EOL);
