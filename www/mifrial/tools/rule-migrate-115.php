<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Repository\RuleSpaceCatalogRepository;
use Mifrial\Roleplay\RuleSpace\Service\RuleRevisionSpecGuard;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogItemTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogSectionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceRevisionCatalogTable;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'show::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-115.php [--space=13] [--from=114] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 114);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Карточки с движением, которым задаётся предельная высота шага.
 */
const MOVEMENT_CODES_115 = ['walk', 'run', 'sprint', 'jump', 'careful-movement'];

/**
 * Предел шага: `H/4` у обычного движения, `H/2` у осторожного.
 *
 * @param string $code Код карточки.
 *
 * @return array<string, mixed> Формула `stepHeight`.
 */
function stepHeight115(string $code): array
{
    return [
        'type' => 'change_size',
        'expression' => ['type' => 'height'],
        'size_delta' => $code === 'careful-movement' ? -1 : -2,
    ];
}

/**
 * Добавляет `stepHeight` во все операции движения.
 *
 * @param array<int, mixed> $operations Операции.
 * @param string $code Код карточки.
 * @param bool $changed Признак изменения.
 *
 * @return array<int, mixed> Операции.
 */
function addStepHeight115(array $operations, string $code, bool &$changed): array
{
    foreach ($operations as $index => $operation) {
        if (!is_array($operation) || ($operation['type'] ?? null) !== 'movement') {
            continue;
        }
        if (array_key_exists('stepHeight', $operation)) {
            continue;
        }

        $operations[$index]['stepHeight'] = stepHeight115($code);
        $changed = true;
    }

    return $operations;
}

/**
 * Спека с пределом шага или null, если менять нечего.
 *
 * @param array<string, mixed> $spec Спека.
 * @param string $code Код карточки.
 *
 * @return array<string, mixed>|null Спека или null.
 */
function withStepHeight115(array $spec, string $code): ?array
{
    $changed = false;
    $operations = $spec['operations'] ?? null;
    if (is_array($operations)) {
        $spec['operations'] = addStepHeight115($operations, $code, $changed);
    }

    $steps = $spec['process']['steps'] ?? null;
    if (is_array($steps)) {
        foreach ($steps as $index => $step) {
            if (!is_array($step) || !is_array($step['operations'] ?? null)) {
                continue;
            }
            $steps[$index]['operations'] = addStepHeight115($step['operations'], $code, $changed);
        }
        $spec['process']['steps'] = $steps;
    }

    return $changed ? $spec : null;
}

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog115(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
{
    $container = $locator->get(ISmartTableContainer::class);
    $gateway = $container->get(ISmartTableGateway::class);
    if (!$gateway instanceof ISmartTableGateway) {
        $errors[] = 'catalog: SmartTable gateway is unavailable';

        return null;
    }

    $repository = new RuleSpaceCatalogRepository(
        $gateway->open(RuleSpaceCatalogSectionTable::class)->records(),
        $gateway->open(RuleSpaceCatalogItemTable::class)->records(),
        $gateway->open(RuleSpaceRevisionCatalogTable::class)->records(),
    );
    $version = $repository->findLatestSectionVersion($spaceId);
    if ($version === null) {
        $errors[] = 'catalog: no latest section snapshot';

        return null;
    }

    return $repository->getBySectionVersion($spaceId, $version);
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$stats = [
    'changed' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if (!in_array($code, MOVEMENT_CODES_115, true)) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $spec = withStepHeight115($record->getSpecDocument(), $code);
    if ($spec === null) {
        $stats['errors'][] = $code . ': менять нечего (повторная миграция?)';
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $body = new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    );
    $read = RuleSpecs::read($record->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['changed'][] = $code;
    $entries[] = RuleCommitEntry::put($code, $body);
}

$catalog = currentCatalog115($locator, $spaceId, $stats['errors']);

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== [] || $catalog === null) {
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
