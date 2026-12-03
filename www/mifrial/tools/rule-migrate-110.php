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
    fwrite(STDOUT, "php tools/rule-migrate-110.php [--space=13] [--from=109] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 109);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Коды каталога родословной, доступные всем ступеням Грогхаар.
 */
const LINEAGE_CODES_110 = [
    'lineage-resistance',
    'lineage-defense',
    'lineage-dexterity',
    'lineage-perception',
    'lineage-strength',
    'lineage-endurance',
    'lineage-magic',
];

/**
 * Признак по коду или созданная запись.
 *
 * @param IKeywords $keywords Каталог.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId110(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Обёртка расовой ступени Дарграна Блюта.
 *
 * @param int $x Число выбираемых эффектов.
 *
 * @return array<string, mixed> Спека черты.
 */
function wrapperSpec110(int $x): array
{
    return [
        'type' => 'trait',
        'zones' => [],
        'requirements' => [],
        'grants' => [
            [
                'level' => 1,
                'grants' => [
                    [
                        'type' => 'lineage_access',
                        'codes' => LINEAGE_CODES_110,
                        'permanent' => true,
                    ],
                    [
                        'type' => 'lineage_modify',
                        'x' => $x,
                        'n' => 2,
                        't' => 6000,
                        'permanent' => true,
                    ],
                ],
            ],
        ],
        'parent_ability_code' => null,
    ];
}

/**
 * Карточки G7: три расовые обёртки Дарграна Блюта.
 *
 * @param array<string, int> $keywords Id признаков по коду.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function g7Rules110(array $keywords): array
{
    return [
        'dragon-blood-shvach' => [
            'type' => 'ability',
            'name' => 'Даргран Блют: швач',
            'description' => 'Ступень швача: доступ ко всему каталогу родословной и один выбираемый эффект '
                . 'на 2 хода с откатом 10 часов.',
            'keywords' => [$keywords['trait'], $keywords['racial']],
            'spec' => wrapperSpec110(1),
            'note' => 'Выдаётся швачу автоматически при сборке расового пакета (G7).',
        ],
        'dragon-blood-darhat' => [
            'type' => 'ability',
            'name' => 'Даргран Блют: дархат',
            'description' => 'Ступень дархата: доступ ко всему каталогу родословной и один выбираемый эффект '
                . 'на 2 хода с откатом 10 часов.',
            'keywords' => [$keywords['trait'], $keywords['racial']],
            'spec' => wrapperSpec110(1),
            'note' => 'Выдаётся дархату автоматически при сборке расового пакета (G7).',
        ],
        'dragon-blood-arghat' => [
            'type' => 'ability',
            'name' => 'Даргран Блют: аргхат',
            'description' => 'Ступень аргхата: доступ ко всему каталогу родословной и два выбираемых эффекта '
                . 'на 2 хода с откатом 10 часов.',
            'keywords' => [$keywords['trait'], $keywords['racial']],
            'spec' => wrapperSpec110(2),
            'note' => 'Выдаётся аргхату автоматически при сборке расового пакета (G7).',
        ],
    ];
}

/**
 * Тело расы с добавленными автоматическими ссылками. null — добавлять нечего.
 *
 * @param RuleVersionRecord $record Запись расы.
 * @param array<int, string> $abilityCodes Новые автоматические ссылки.
 *
 * @return RuleVersionBody|null Тело или null.
 */
function raceBody110(RuleVersionRecord $record, array $abilityCodes): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    $existing = [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && is_string($ability['ability_code'] ?? null)) {
            $existing[$ability['ability_code']] = true;
        }
    }

    $added = false;
    foreach ($abilityCodes as $code) {
        if (isset($existing[$code])) {
            continue;
        }

        $abilities[] = ['ability_code' => $code, 'automatic' => true];
        $existing[$code] = true;
        $added = true;
    }

    if (!$added) {
        return null;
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
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog110(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещениями G7.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, array{0: string, 1: int}> $targets Карточка => секция и порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function g7Catalog110(RuleSpaceCatalog $catalog, array $targets): RuleSpaceCatalog
{
    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
    }

    foreach ($targets as $code => $target) {
        if (!isset($placed[$code])) {
            $placements[] = new RuleSpaceCatalogPlacement($code, $target[0], $target[1]);
        }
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
    'trait' => keywordId110($keywords, 'trait', 'Черта'),
    'racial' => keywordId110($keywords, 'racial', 'Расовая'),
];

$raceAbilities = [
    'groghaar-darhat' => ['natural-horns', 'dragon-visage', 'dragon-blood-darhat'],
    'groghaar-shvach' => [
        'natural-claws',
        'natural-tail',
        'dragon-visage',
        'fire-resistance',
        'natural-horns',
        'dragon-blood-shvach',
    ],
    'groghaar-arghat' => [
        'natural-maw',
        'natural-horns',
        'natural-claws',
        'hidden-claws',
        'natural-tail',
        'dragon-visage',
        'fire-resistance',
        'great-selection',
        'dragon-blood-arghat',
    ],
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];
$raceRecords = [];

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = $record->getType();
    if ($record->getType() === 'race' && isset($raceAbilities[$record->getCode()])) {
        $raceRecords[$record->getCode()] = $record;
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

$rules = g7Rules110($keywordIds);
foreach ($rules as $code => $rule) {
    if (isset($codes[$code])) {
        $stats['errors'][] = $code . ': карточка уже существует в ревизии';
        continue;
    }

    $read = RuleSpecs::read($rule['type'], $rule['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    $stats['added'][] = $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($rule['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $rule['type'],
        $rule['name'],
        $rule['description'],
        $rule['spec'],
        $rule['keywords'],
        [],
        'needs_work',
        $rule['note'],
    ));
}

foreach ($raceAbilities as $raceCode => $abilityCodes) {
    $record = $raceRecords[$raceCode] ?? null;
    if (!$record instanceof RuleVersionRecord) {
        $stats['errors'][] = $raceCode . ': раса не найдена в ревизии';
        continue;
    }

    $known = $codes + array_fill_keys($stats['added'], 'ability');
    foreach ($abilityCodes as $abilityCode) {
        if (!isset($known[$abilityCode])) {
            $stats['errors'][] = $raceCode . ': способность «' . $abilityCode . '» не найдена';
        }
    }

    $body = raceBody110($record, $abilityCodes);
    if ($body === null) {
        $stats['errors'][] = $raceCode . ': все автоматические ссылки уже есть';
        continue;
    }

    $entries[] = RuleCommitEntry::put($raceCode, $body);
    $stats['changed'][] = $raceCode;
}

$catalog = currentCatalog110($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $targets = [
        'dragon-blood-shvach' => ['abilities-innate-individual', 3221],
        'dragon-blood-darhat' => ['abilities-innate-individual', 3222],
        'dragon-blood-arghat' => ['abilities-innate-individual', 3223],
    ];
    $catalog = g7Catalog110($catalog, $targets);
}

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== []) {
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
