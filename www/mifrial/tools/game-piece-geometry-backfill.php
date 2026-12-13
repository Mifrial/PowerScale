<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Dto\ListQuery;
use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Game\Dto\GamePieceRecord;
use Mifrial\Roleplay\Game\Repository\GamePieceRepository;
use Mifrial\Roleplay\Game\Repository\GameSceneRepository;
use Mifrial\Roleplay\Game\Service\GameScenePortFactory;
use Mifrial\Roleplay\Game\Table\GamePieceTable;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/game-piece-geometry-backfill.php [--commit]\n");
    exit(0);
}

$commit = isset($options['commit']);

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$gateway = $locator->get(ISmartTableContainer::class)->get(ISmartTableGateway::class);
if (!$gateway instanceof ISmartTableGateway) {
    fwrite(STDERR, "Не удалось получить шлюз таблиц\n");
    exit(1);
}

$factory = new GameScenePortFactory();
$entries = $factory->createRosterEntry($locator);
$scenes = new GameSceneRepository($gateway);
$pieces = new GamePieceRepository($gateway);
$records = $gateway->open(GamePieceTable::class)->records();

$stats = [
    'scanned' => 0,
    'changed' => 0,
    'skipped' => 0,
    'errors' => [],
];
$sceneCache = [];

$process = static function (array $row) use (
    $entries,
    $scenes,
    $pieces,
    $commit,
    &$stats,
    &$sceneCache,
): void {
    $piece = GamePieceRecord::fromNormalized($row);
    $stats['scanned']++;
    if (!in_array($piece->getActorKind(), ['character', 'npc'], true) || $piece->getActorId() === null) {
        $stats['skipped']++;

        return;
    }

    try {
        $sceneId = $piece->getSceneId();
        if (!isset($sceneCache[$sceneId])) {
            $sceneCache[$sceneId] = $scenes->getById($sceneId);
        }

        $entry = $entries->resolve($sceneCache[$sceneId], [
            'kind' => $piece->getActorKind(),
            'id' => $piece->getActorId(),
        ]);
    } catch (Throwable $exception) {
        $stats['errors'][] = $piece->getId() . ': ' . $exception->getMessage();

        return;
    }

    $current = [
        'height' => $piece->getHeight(),
        'radius' => $piece->getRadius(),
        'base' => $piece->getBase(),
    ];
    if (!$entries->geometryChanged($entry, $current)) {
        $stats['skipped']++;

        return;
    }

    $stats['changed']++;
    fwrite(STDOUT, sprintf(
        "piece %d: height %s -> %d, radius %d -> %d\n",
        $piece->getId(),
        $piece->getHeight() === null ? 'null' : (string) $piece->getHeight(),
        $entry['height'],
        $piece->getRadius(),
        $entry['radius'],
    ));

    if (!$commit) {
        return;
    }

    try {
        $pieces->updateGeometry($piece->getId(), [
            'height' => $entry['height'],
            'base' => $entry['base'],
            'radius' => $entry['radius'],
        ]);
    } catch (Throwable $exception) {
        $stats['errors'][] = $piece->getId() . ': ' . $exception->getMessage();
    }
};

$offset = 0;
do {
    $list = $records->getList(ListQuery::fromOptions([
        'sort' => ['id' => 'asc'],
        'limit' => 10000,
        'offset' => $offset,
        'countTotal' => false,
    ]));
    $rows = $list->rows();
    foreach ($rows as $row) {
        $process($row);
    }

    $offset += count($rows);
} while (count($rows) === 10000);

fwrite(STDOUT, json_encode([
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== []) {
    exit(2);
}
