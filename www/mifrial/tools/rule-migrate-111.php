<?php

declare(strict_types=1);

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Service\RuleRevisionSpecGuard;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'show::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-111.php [--space=13] [--from=110] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 110);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Диапазон роста вида или расы в ипари.
 *
 * Люди (кроме когира) и эльфы — 7↓3…11↓3, среднее 9↓3; дракониды, орки и
 * когир — 8↓3…12↓3, среднее 10↓3; швач — 5↓3…7↓3, среднее 6↓3; дворфы —
 * 6↓3…8↓3, среднее 7↓3; яппи — 4↓3…6↓3, среднее 5↓3. Остальные наследуют.
 *
 * @param int $min Нижняя граница.
 * @param int $avg Среднее.
 * @param int $max Верхняя граница.
 *
 * @return array{min: array{base: int, size: int}, avg: array{base: int, size: int}, max: array{base: int, size: int}}
 *         Документ диапазона.
 */
function height111(int $min, int $avg, int $max): array
{
    return [
        'min' => ['base' => $min, 'size' => -3],
        'avg' => ['base' => $avg, 'size' => -3],
        'max' => ['base' => $max, 'size' => -3],
    ];
}

/**
 * Рост по кодам ревизии 111.
 *
 * @return array<string, array<string, array{base: int, size: int}>> Код => диапазон.
 */
function heights111(): array
{
    return [
        'human' => height111(7, 9, 11),
        'elves' => height111(7, 9, 11),
        'draconids' => height111(8, 10, 12),
        'orcs' => height111(8, 10, 12),
        'groghaar' => height111(8, 10, 12),
        'kogir' => height111(8, 10, 12),
        'groghaar-shvach' => height111(5, 6, 7),
        'dwarves' => height111(6, 7, 8),
        'ptitselyud' => height111(4, 5, 6),
    ];
}

/**
 * Тело правила с добавленным диапазоном роста.
 *
 * @param RuleVersionRecord $record Запись ревизии.
 * @param array<string, array{base: int, size: int}> $height Диапазон.
 *
 * @return RuleVersionBody Тело.
 */
function raceBody111(RuleVersionRecord $record, array $height): RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $spec['height'] = $height;

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    );
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$slice = $spaces->getRevision($spaceId, $from);
$heights = heights111();
$entries = [];
$stats = ['changed' => [], 'unchanged' => [], 'missing' => [], 'errors' => []];
$seen = [];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $type = $record->getType();
    if ($type !== 'race' && $type !== 'species') {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $spec = $record->getSpecDocument();
    if (isset($spec['height'])) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        $stats['unchanged'][] = $code;
        continue;
    }

    $height = $heights[$code] ?? null;
    if ($height === null) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        $stats['unchanged'][] = $code;
        continue;
    }

    $seen[$code] = true;
    $body = raceBody111($record, $height);
    $read = RuleSpecs::read($type, $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($height, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['changed'][] = $code;
    $entries[] = RuleCommitEntry::put($code, $body);
}

foreach (array_keys($heights) as $code) {
    if (!isset($seen[$code])) {
        $stats['missing'][] = $code;
    }
}

$catalog = $spaces->getCatalog($spaceId, $from);

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== [] || $stats['missing'] !== []) {
    fwrite(STDERR, "Есть ошибки; публикация остановлена.\n");
    exit(2);
}

$guard = new RuleRevisionSpecGuard($locator->get(IRuleContainer::class)->get(IRules::class));
try {
    $guard->assertEntries($spaceId, $entries, $from);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Состав не проходит проверку: ' . $exception->getMessage() . PHP_EOL);
    if (method_exists($exception, 'getErrorDetails')) {
        $details = $exception->getErrorDetails();
        fwrite(STDOUT, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    exit(3);
}

if (!$commit) {
    fwrite(STDOUT, "Dry-run: состав проходит проверку ревизии.\n");
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
