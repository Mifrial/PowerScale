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
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogPlacement;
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
    fwrite(STDOUT, "php tools/rule-migrate-122.php [--space=13] [--from=121] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 121);
$to = $from + 1;
$commit = isset($options['commit']);

const LINEAGE_STATE_CODE_122 = 'lineage';
const LINEAGE_DEFENSE_CODE_122 = 'lineage-defense';
const STRENGTHENING_SOURCE_122 = 'strengthening';
const SOURCE_SECTION_122 = 'basic-sources';
const SOURCE_SORT_122 = 55000;

/**
 * Тело источника «Усиление».
 *
 * @return RuleVersionBody Тело.
 */
function strengtheningSource122(): RuleVersionBody
{
    return new RuleVersionBody(
        'source',
        'Усиление',
        'Источник временных модификаторов кожи и защиты.',
        [],
        [],
        [],
        'needs_work',
        'Источник Дарграна Блюта: слот защиты кожи.',
    );
}

/**
 * Тело состояния с усилением кожи вместо отдельного абсолютного слоя.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function lineageDefenseBody122(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $catalog = is_array($spec['effects_by_code'] ?? null) ? $spec['effects_by_code'] : [];
    $rows = is_array($catalog[LINEAGE_DEFENSE_CODE_122] ?? null) ? $catalog[LINEAGE_DEFENSE_CODE_122] : [];
    $current = $rows[0] ?? null;
    if (
        is_array($current)
        && ($current['type'] ?? null) === 'defense_slot'
        && ($current['target_item_code'] ?? null) === 'skin'
        && ($current['source_code'] ?? null) === STRENGTHENING_SOURCE_122
        && ($current['durability'] ?? null) === 10
        && is_array($current['value'] ?? null)
        && ($current['value']['base'] ?? null) === 4
        && ($current['value']['size'] ?? null) === 0
    ) {
        return null;
    }

    $catalog[LINEAGE_DEFENSE_CODE_122] = [[
        'type' => 'defense_slot',
        'target_item_code' => 'skin',
        'value' => ['base' => 4, 'size' => 0],
        'durability' => 10,
        'source_code' => STRENGTHENING_SOURCE_122,
        'protects_internal' => false,
        'per_unit' => false,
    ]];
    $spec['effects_by_code'] = $catalog;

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

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog122(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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

/**
 * Каталог с размещением источника.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param string $code Код.
 * @param string $section Секция.
 * @param int $sort Порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function sourceCatalog122(RuleSpaceCatalog $catalog, string $code, string $section, int $sort): RuleSpaceCatalog
{
    $placements = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        if ($placement->getRuleCode() === $code) {
            return $catalog;
        }
    }

    $placements[] = new RuleSpaceCatalogPlacement($code, $section, $sort);

    return RuleSpaceCatalog::fromParts($catalog->getSections(), $placements);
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
$codes = [];
$stats = ['changed' => [], 'added' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    if ($code !== LINEAGE_STATE_CODE_122) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $body = lineageDefenseBody122($record);
    if ($body === null) {
        $stats['errors'][] = $code . ': менять нечего (повторная миграция?)';
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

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

if (isset($codes[STRENGTHENING_SOURCE_122])) {
    $stats['errors'][] = STRENGTHENING_SOURCE_122 . ': правило уже существует в ревизии';
} else {
    $body = strengtheningSource122();
    $read = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = STRENGTHENING_SOURCE_122 . ': ' . $read->getShapeKey();
    }

    if ($show === STRENGTHENING_SOURCE_122) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = STRENGTHENING_SOURCE_122;
    $entries[] = RuleCommitEntry::put(STRENGTHENING_SOURCE_122, $body);
}

$catalog = currentCatalog122($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = sourceCatalog122($catalog, STRENGTHENING_SOURCE_122, SOURCE_SECTION_122, SOURCE_SORT_122);
}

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
