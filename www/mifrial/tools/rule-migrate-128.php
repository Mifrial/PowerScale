<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Keyword\Exception\KeywordNotFoundException;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Keyword\Interface\Service\IKeywords;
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
    fwrite(STDOUT, "php tools/rule-migrate-128.php [--space=13] [--from=127] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 127);
$to = $from + 1;
$commit = isset($options['commit']);

const SMALL_BASE_CODE_128 = 'small-base';
const SMALL_BASE_SECTION_128 = 'abilities-innate-individual';
const SMALL_BASE_SORT_128 = 3228;

/**
 * Карточки, которым нужна автоматическая «Малая база».
 *
 * @return array<int, string> Коды рас.
 */
function smallBaseRaces128(): array
{
    return ['groghaar-shvach', 'yappi'];
}

/**
 * Документ новой черты.
 *
 * @param array<int, int> $keywordIds Признаки.
 *
 * @return array<string, mixed> Карточка.
 */
function smallBaseRule128(array $keywordIds): array
{
    return [
        'type' => 'ability',
        'name' => 'Малая база',
        'description' => 'Диаметр вашей базы на 1 размер меньше.',
        'keywords' => $keywordIds,
        'spec' => [
            'type' => 'trait',
            'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
            'requirements' => [],
            'base_size_delta' => -1,
            'parent_ability_code' => null,
        ],
    ];
}

/**
 * Добавляет автоматическую ссылку на черту.
 *
 * @param RuleVersionRecord $record Раса или вид.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function raceWithSmallBase128(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $row) {
        if (
            is_array($row)
            && ($row['ability_code'] ?? null) === SMALL_BASE_CODE_128
            && ($row['automatic'] ?? false) === true
        ) {
            return null;
        }
    }

    $found = false;
    foreach ($abilities as $index => $row) {
        if (is_array($row) && ($row['ability_code'] ?? null) === SMALL_BASE_CODE_128) {
            $abilities[$index]['automatic'] = true;
            $found = true;
        }
    }

    if (!$found) {
        $abilities[] = ['ability_code' => SMALL_BASE_CODE_128, 'automatic' => true];
    }

    $spec['abilities'] = $abilities;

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
 * Id признака по коду или названию.
 *
 * @param IKeywords $keywords Сервис признаков.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId128(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Снимок.
 */
function currentCatalog128(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Добавляет размещение новой черты.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 *
 * @return RuleSpaceCatalog Снимок.
 */
function catalogWithSmallBase128(RuleSpaceCatalog $catalog): RuleSpaceCatalog
{
    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
    }

    if (!isset($placed[SMALL_BASE_CODE_128])) {
        $placements[] = new RuleSpaceCatalogPlacement(
            SMALL_BASE_CODE_128,
            SMALL_BASE_SECTION_128,
            SMALL_BASE_SORT_128,
        );
    }

    return RuleSpaceCatalog::fromParts($catalog->getSections(), $placements);
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$keywords = $locator->get(IKeywordContainer::class)->get(IKeywords::class);
if (!$keywords instanceof IKeywords) {
    fwrite(STDERR, "Не удалось получить сервис признаков\n");
    exit(1);
}

$keywordIds = [
    keywordId128($keywords, 'trait', 'Черта'),
    keywordId128($keywords, 'racial', 'Расовая'),
];

$slice = $spaces->getRevision($spaceId, $from);
$codes = [];
foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
}

$entries = [];
$stats = [
    'changed' => [],
    'added' => [],
    'errors' => [],
];
$hasSmallBase = false;

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if ($code === SMALL_BASE_CODE_128) {
        $hasSmallBase = true;
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    if (!in_array($code, smallBaseRaces128(), true)) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $body = raceWithSmallBase128($record);
    if ($body === null) {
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

if (!$hasSmallBase) {
    $rule = smallBaseRule128($keywordIds);
    $read = RuleSpecs::read($rule['type'], $rule['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = SMALL_BASE_CODE_128 . ': ' . $read->getShapeKey();
    }

    if ($show === SMALL_BASE_CODE_128) {
        fwrite(STDOUT, json_encode($rule['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = SMALL_BASE_CODE_128;
    $entries[] = RuleCommitEntry::put(SMALL_BASE_CODE_128, new RuleVersionBody(
        $rule['type'],
        $rule['name'],
        $rule['description'],
        $rule['spec'],
        $rule['keywords'],
        [],
        'ready',
        '',
    ));
}

$foundRaces = array_values(array_filter(smallBaseRaces128(), static fn (string $code): bool => isset($codes[$code])));
if (count($foundRaces) !== count(smallBaseRaces128())) {
    $stats['errors'][] = 'race: не найдены ' . implode(', ', array_diff(smallBaseRaces128(), $foundRaces));
}

$catalog = currentCatalog128($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = catalogWithSmallBase128($catalog);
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
