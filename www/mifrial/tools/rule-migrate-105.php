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
    fwrite(STDOUT, "php tools/rule-migrate-105.php [--space=13] [--from=104] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 104);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Признак по коду или созданная запись.
 *
 * @param IKeywords $keywords Каталог.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId105(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Размерная пара.
 *
 * @param int $base База.
 * @param int $size Размер.
 *
 * @return array{base: int, size: int} Пара.
 */
function dim105(int $base, int $size = 0): array
{
    return ['base' => $base, 'size' => $size];
}

/**
 * Карточки G3.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function g3Rules105(): array
{
    $characteristic = static function (string $code): array {
        return ['type' => 'characteristic_modify', 'characteristic_code' => $code, 'amount' => 3];
    };

    return [
        'lineage' => [
            'type' => 'state',
            'name' => 'Даргран Блют',
            'description' => 'Сила драконьей крови: выбранные эффекты родословной. Длительность — N ходов, '
                . 'после — откат T ходов. Выбор ограничен способностью «Даргран Блют».',
            'keywords' => [],
            'spec' => [
                'icon_code' => 'mdi-dna',
                'value_type' => 'flag',
                'aggregation' => 'max',
                'effects' => [],
                'effects_by_code' => [
                    'lineage-resistance' => [[
                        'type' => 'resistance',
                        'damage_type_code' => 'magic-damage',
                        'value' => dim105(3),
                        'source_code' => 'lineage',
                        'protects_internal' => false,
                        'per_unit' => false,
                    ]
                    ],
                    'lineage-defense' => [[
                        'type' => 'defense',
                        'value' => dim105(4),
                        'durability' => null,
                        'source_code' => 'lineage',
                        'protects_internal' => false,
                        'per_unit' => false,
                    ]
                    ],
                    'lineage-dexterity' => [$characteristic('dexterity')],
                    'lineage-perception' => [$characteristic('perception')],
                    'lineage-strength' => [$characteristic('strength')],
                    'lineage-endurance' => [$characteristic('endurance')],
                    'lineage-magic' => [$characteristic('magic-power')],
                ],
                'parameters' => [
                    ['code' => 'codes', 'type' => 'code', 'max_choices' => 2, 'default' => []],
                    ['code' => 'duration', 'type' => 'duration', 'default' => 2],
                ],
                'ticks' => [],
            ],
            'note' => 'Каталог эффектов; выбор кодов приходит из активации Дарграна Блюта.',
        ],
        'lineage-cooldown' => [
            'type' => 'state',
            'name' => 'Откат Дарграна Блюта',
            'description' => 'Драконья кровь остывает: воззвать к родословной нельзя, пока откат не пройдёт.',
            'keywords' => [],
            'spec' => [
                'icon_code' => 'mdi-timer-sand',
                'value_type' => 'flag',
                'aggregation' => 'max',
                'effects' => [],
                'parameters' => [
                    ['code' => 'duration', 'type' => 'duration', 'default' => 6000],
                ],
                'ticks' => [],
            ],
            'note' => 'Блокировщик повторной активации; проверяется рантаймом Дарграна Блюта.',
        ],
        'dragon-blood' => [
            'type' => 'ability',
            'name' => 'Даргран Блют',
            'description' => 'Воззвать к силе драконьей крови. Сопутствующее действие: прогресс копится за каждый '
                . 'потраченный ОД; по завершении выбирается X эффектов родословной на N ходов, затем откат T ходов.',
            'keywords' => [],
            'spec' => [
                'type' => 'action',
                'zones' => [],
                'requirements' => [],
                'grants' => [],
                'parent_ability_code' => null,
                'parameters' => [
                    [
                        'code' => 'x',
                        'label' => 'X',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 1,
                        'min' => 1,
                        'max' => 2,
                    ],
                    [
                        'code' => 'n',
                        'label' => 'N',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 2,
                        'min' => 1,
                    ],
                    [
                        'code' => 't',
                        'label' => 'T',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 6000,
                        'min' => 0,
                    ],
                ],
                'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
                'action_effects' => [['type' => 'apply_state', 'state_code' => 'lineage']],
            ],
            'note' => 'Сопутствующее действие и прогресс — G4a; сейчас действие обычное.',
        ],
    ];
}

/**
 * Карточка вида с добавленной автоматической способностью.
 *
 * @param RuleVersionRecord $record Запись.
 * @param string $abilityCode Код способности.
 * @param array<string, array{base: int, size: int}> $parameters Параметры.
 *
 * @return RuleVersionBody Тело.
 */
function draconidsBody105(RuleVersionRecord $record, string $abilityCode, array $parameters): RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    $abilities[] = [
        'ability_code' => $abilityCode,
        'automatic' => true,
        'parameters' => $parameters,
    ];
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
function currentCatalog105(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещениями G3.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, array{0: string, 1: int}> $targets Карточка => секция и порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function g3Catalog105(RuleSpaceCatalog $catalog, array $targets): RuleSpaceCatalog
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
    'trait' => keywordId105($keywords, 'trait', 'Черта'),
    'racial' => keywordId105($keywords, 'racial', 'Расовая'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];
$speciesRecord = null;

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
    if ($record->getCode() === 'draconids') {
        $speciesRecord = $record;
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

if (!$speciesRecord instanceof RuleVersionRecord) {
    $stats['errors'][] = 'draconids: вид не найден в ревизии';
}

foreach (g3Rules105() as $code => $rule) {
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
        $rule['note'] !== '' ? $rule['note'] : 'Карточка линии Грогхаар (G3).',
    ));
}

if ($speciesRecord instanceof RuleVersionRecord) {
    $parameters = [
        'x' => dim105(1),
        'n' => dim105(2),
        't' => dim105(6000),
    ];
    $entries[] = RuleCommitEntry::put('draconids', draconidsBody105($speciesRecord, 'dragon-blood', $parameters));
    $stats['changed'][] = 'draconids';
}

$catalog = currentCatalog105($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $targets = [
        'dragon-blood' => ['abilities-innate-individual', 3216],
        'lineage' => ['scenes-states', 53800],
        'lineage-cooldown' => ['scenes-states', 53900],
    ];
    $catalog = g3Catalog105($catalog, $targets);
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
