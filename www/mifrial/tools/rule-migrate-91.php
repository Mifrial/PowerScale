<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Keyword\Exception\KeywordNotFoundException;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Keyword\Interface\Service\IKeywords;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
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
    fwrite(STDOUT, "php tools/rule-migrate-91.php [--space=13] [--from=90] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 90);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog91(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Пустая цена модификатора.
 *
 * @return array<string, mixed> Цена.
 */
function emptyPrice91(): array
{
    return [
        'factor' => null,
        'add_gm' => null,
        'add_gm_per_100g' => null,
        'min_final_gm' => null,
        'by_keyword' => null,
    ];
}

/**
 * Модификатор «Одеревенелая кожа».
 *
 * @return array<string, mixed> Спека.
 */
function barkSkinPerfectionSpec91(): array
{
    return [
        'type_code' => 'racial',
        'applies' => ['keyword_all' => ['armor-item'], 'keyword_any' => [], 'keyword_none' => []],
        'price' => emptyPrice91(),
        'effects' => [[
            'text' => 'Кора Терондила, что помнит весну: защита +2 от совершенства, '
                . 'сопротивление электричеству +5 и магии +1 от кожи. Надёжность слоёв 10.',
        ]],
        'operations' => [
            [
                'type' => 'defense_slot',
                'source_code' => 'perfection',
                'durability' => 10,
                'value' => ['type' => 'literal', 'value' => ['base' => 2, 'size' => 0]],
            ],
            [
                'type' => 'resistance',
                'damage_type_code' => 'electricity',
                'mode' => 'add',
                'value' => 5,
                'durability' => 10,
                'source_code' => 'skin-source',
            ],
            [
                'type' => 'resistance',
                'damage_type_code' => 'magic-damage',
                'mode' => 'add',
                'value' => 1,
                'durability' => 10,
                'source_code' => 'skin-source',
            ],
        ],
    ];
}

/**
 * Модификатор «Большое покрытие».
 *
 * @return array<string, mixed> Спека.
 */
function greatCoverageReliabilitySpec91(): array
{
    return [
        'type_code' => 'racial',
        'applies' => ['keyword_all' => ['armor-item'], 'keyword_any' => [], 'keyword_none' => []],
        'price' => emptyPrice91(),
        'effects' => [[
            'text' => 'Кора зрелого Терондила: надёжность доспеха 4, Ловкость не выше Стойкости − 2.',
        ]],
        'operations' => [
            ['type' => 'armor_reliability', 'set' => 4],
            ['type' => 'characteristic_limit', 'characteristic_code' => 'dexterity', 'delta' => -2],
        ],
    ];
}

/**
 * Спека «Деревянного доспеха».
 *
 * @return array<string, mixed> Спека.
 */
function woodArmorItemSpec91(): array
{
    return [
        'category' => 'equipment',
        'cost_gm' => null,
        'innate' => true,
        'weight' => null,
        'special_rule_codes' => [],
        'projectile' => false,
        'armor' => [
            'defense_slots' => [[
                'defense' => ['base' => 10, 'size' => 0],
                'durability' => 2,
                'source_code' => 'armor',
                'protects_internal' => false,
            ]],
            'resistance_slots' => [[
                'damage_type_code' => 'electricity',
                'value' => ['base' => 10, 'size' => 0],
                'durability' => 2,
                'source_code' => 'armor',
                'protects_internal' => false,
            ]],
            'characteristic_limits' => [[
                'characteristic_code' => 'dexterity',
                'limit' => ['type' => 'characteristic', 'characteristic_code' => 'endurance', 'modifier' => 0],
            ]],
        ],
    ];
}

/**
 * Расовый грант-модификатор.
 *
 * @param string $itemCode Предмет.
 * @param string $modifierCode Модификатор.
 *
 * @return array<string, mixed> Грант.
 */
function itemModificationGrant91(string $itemCode, string $modifierCode): array
{
    return [
        'type' => 'item_modification',
        'item_code' => $itemCode,
        'modifier_code' => $modifierCode,
        'permanent' => true,
    ];
}

/**
 * Спека черты с одним грантом.
 *
 * @param int $cost Цена ОС.
 * @param array<int, array<string, mixed>> $grants Гранты.
 * @param array<int, array<string, mixed>> $requirements Требования.
 *
 * @return array<string, mixed> Спека.
 */
function traitSpec91(int $cost, array $grants, array $requirements = []): array
{
    return [
        'type' => 'trait',
        'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [$cost]]],
        'grants' => [['level' => 1, 'grants' => $grants]],
        'parameters' => [],
        'requirements' => $requirements === []
            ? []
            : [['level' => 1, 'requirements' => $requirements]],
        'parent_ability_code' => null,
    ];
}

/**
 * Добавляет ссылку на способность расе.
 *
 * @param array<string, mixed> $spec Спека расы.
 * @param string $code Код способности.
 *
 * @return array<string, mixed> Спека.
 */
function withAbility91(array $spec, string $code): array
{
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && ($ability['ability_code'] ?? null) === $code) {
            return $spec;
        }
    }

    $abilities[] = ['ability_code' => $code, 'automatic' => false];
    $spec['abilities'] = $abilities;

    return $spec;
}

/**
 * Признак по коду или созданная запись.
 *
 * @param IKeywords $keywords Каталог.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId91(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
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

$traitKeyword = keywordId91($keywords, 'trait', 'Черта');
$racialKeyword = keywordId91($keywords, 'racial', 'Расовая');
$armorItemKeyword = keywordId91($keywords, 'armor-item', 'Доспех');
$naturalSectionKeyword = keywordId91($keywords, 'item-section-natural', 'Естественное');

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'errors' => []];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    $spec = $record->getSpecDocument();
    $changed = $spec;

    if ($code === 'teron') {
        foreach (['bark-skin', 'wood-armor', 'great-coverage'] as $abilityCode) {
            $changed = withAbility91($changed, $abilityCode);
        }
    }

    if ($changed === $spec) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $stats['changed'][] = $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $read = RuleSpecs::read($record->getType(), $changed);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $changed,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    ));
}

$newRules = [
    'skin-source' => [
        'type' => 'source',
        'name' => 'Кожа',
        'description' => 'Источник природных слоёв кожи: сопротивления, которые даёт кора.',
        'spec' => [],
        'keywords' => [],
        'note' => 'Источник слоёв кожи.',
    ],
    'racial' => [
        'type' => 'item_modifier_type',
        'name' => 'Расовое',
        'description' => 'Модификатор врождённого предмета, который даёт раса или черта.',
        'spec' => ['exclusive' => false],
        'keywords' => [],
        'note' => 'Цена модификатора при гранте игнорируется.',
    ],
    'bark-skin-perfection' => [
        'type' => 'item_modifier',
        'name' => 'Одеревенелая кожа',
        'description' => 'Кора Терондила: слой защиты от совершенства и сопротивления от кожи.',
        'spec' => barkSkinPerfectionSpec91(),
        'keywords' => [],
        'note' => 'Выдаётся чертой bark-skin; в шопе не продаётся.',
    ],
    'great-coverage-reliability' => [
        'type' => 'item_modifier',
        'name' => 'Большое покрытие',
        'description' => 'Зрелая кора: надёжность доспеха 4 и жёсткий лимит Ловкости.',
        'spec' => greatCoverageReliabilitySpec91(),
        'keywords' => [],
        'note' => 'Выдаётся чертой great-coverage; в шопе не продаётся.',
    ],
    'wood-armor-item' => [
        'type' => 'item',
        'name' => 'Деревянный доспех',
        'description' => 'Кора зрелого Терондила: защита 10, сопротивление электричеству 10, надёжность 2.',
        'spec' => woodArmorItemSpec91(),
        'keywords' => [$armorItemKeyword, $naturalSectionKeyword],
        'note' => 'Врождённый предмет; всегда учитывается.',
    ],
    'bark-skin' => [
        'type' => 'ability',
        'name' => 'Одеревенелая кожа',
        'description' => 'Кора Терондила, что помнит весну: защита 2, сопротивления электричеству 5 и магии 1.',
        'spec' => traitSpec91(2, [itemModificationGrant91('skin', 'bark-skin-perfection')]),
        'keywords' => [$traitKeyword, $racialKeyword],
        'note' => 'Расовый модификатор кожи.',
    ],
    'wood-armor' => [
        'type' => 'ability',
        'name' => 'Деревянный доспех',
        'description' => 'Кора зрелого Терондила: защита 10, сопротивление электричеству 10, надёжность 2.',
        'spec' => traitSpec91(1, [[
            'type' => 'item',
            'item_code' => 'wood-armor-item',
            'quantity' => 1,
            'permanent' => true,
        ]]),
        'keywords' => [$traitKeyword, $racialKeyword],
        'note' => 'Врождённый доспех, не занимает руки.',
    ],
    'great-coverage' => [
        'type' => 'ability',
        'name' => 'Большое покрытие',
        'description' => 'Доспех получает надёжность 4 и лимит Ловкости «Стойкость − 2».',
        'spec' => traitSpec91(
            1,
            [itemModificationGrant91('wood-armor-item', 'great-coverage-reliability')],
            [['type' => 'has_ability', 'ability_code' => 'wood-armor', 'min_level' => 1]],
        ),
        'keywords' => [$traitKeyword, $racialKeyword],
        'note' => 'Требует Деревянный доспех.',
    ],
];

foreach ($newRules as $code => $rule) {
    if (isset($codes[$code])) {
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

$catalog = currentCatalog91($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placed[$placement->getRuleCode()] = true;
    }

    $additions = [];
    $targets = [
        'skin-source' => ['basic-sources', 50000],
        'racial' => ['items-other', 900],
        'bark-skin-perfection' => ['items-other', 901],
        'great-coverage-reliability' => ['items-other', 902],
        'wood-armor-item' => ['items-equipment-armor', 901],
        'bark-skin' => ['abilities-innate-individual', 903],
        'wood-armor' => ['abilities-innate-individual', 904],
        'great-coverage' => ['abilities-innate-individual', 905],
    ];
    foreach ($targets as $code => $target) {
        if (!isset($placed[$code])) {
            $additions[] = new RuleSpaceCatalogPlacement($code, $target[0], $target[1]);
        }
    }

    if ($additions !== []) {
        $catalog = RuleSpaceCatalog::fromParts(
            array_values($catalog->getSections()),
            [...$catalog->getPlacements(), ...$additions],
        );
    }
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
        fwrite(STDERR, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    exit(3);
}

if (!$commit) {
    fwrite(STDOUT, "Dry-run: состав проходит проверку ревизии.\n");
    exit(0);
}

$catalog ??= currentCatalog91($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
