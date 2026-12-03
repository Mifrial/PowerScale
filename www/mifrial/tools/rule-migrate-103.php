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
    fwrite(STDOUT, "php tools/rule-migrate-103.php [--space=13] [--from=102] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 102);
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
function keywordId103(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Размерное значение.
 *
 * @param int $base База.
 * @param int $size Размер.
 *
 * @return array<string, int> Пара.
 */
function dimension103(int $base, int $size = 0): array
{
    return ['base' => $base, 'size' => $size];
}

/**
 * Спека черты с фиксированной ценой.
 *
 * @param array<int, array<string, mixed>> $grants Гранты.
 * @param array<string, mixed> $zones Зоны.
 * @param array<int, array<string, mixed>> $parameters Параметры.
 *
 * @return array<string, mixed> Спека.
 */
function traitSpec103(array $grants, array $zones, array $parameters = []): array
{
    return [
        'type' => 'trait',
        'zones' => $zones,
        'grants' => $grants === [] ? [] : [['level' => 1, 'grants' => $grants]],
        'parameters' => $parameters,
        'requirements' => [],
        'parent_ability_code' => null,
    ];
}

/**
 * Карточка черты.
 *
 * @param string $name Название.
 * @param string $description Описание.
 * @param array<string, mixed> $spec Спека.
 * @param array<int, int> $keywords Признаки.
 * @param string $note Заметка.
 *
 * @return array<string, mixed> Карточка.
 */
function traitCard103(string $name, string $description, array $spec, array $keywords, string $note = ''): array
{
    return [
        'type' => 'ability',
        'name' => $name,
        'description' => $description,
        'keywords' => $keywords,
        'spec' => $spec,
        'note' => $note,
    ];
}

/**
 * Модификатор предмета.
 *
 * @param string $name Название.
 * @param string $keyword Признак предмета.
 * @param string $text Текст эффекта.
 * @param array<string, mixed> $operation Операция.
 *
 * @return array<string, mixed> Карточка.
 */
function modifierCard103(string $name, string $keyword, string $text, array $operation): array
{
    return [
        'type' => 'item_modifier',
        'name' => $name,
        'description' => $text,
        'keywords' => [],
        'spec' => [
            'type_code' => 'racial',
            'applies' => ['keyword_all' => [$keyword], 'keyword_any' => [], 'keyword_none' => []],
            'price' => [
                'factor' => null,
                'add_gm' => null,
                'add_gm_per_100g' => null,
                'min_final_gm' => null,
                'by_keyword' => null,
            ],
            'effects' => [['text' => $text]],
            'operations' => [$operation],
        ],
        'note' => '',
    ];
}

/**
 * Карточки G1b.
 *
 * @param array<string, int> $keywords Id признаков по коду.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function bodyRules103(array $keywords): array
{
    $traitKeywords = [$keywords['trait'], $keywords['racial']];
    $one = ['os' => ['kind' => 'array', 'levels_cost' => [1]]];

    return [
        'natural-maw' => traitCard103(
            'Пасть',
            'Пасть вместо рта: зубы — врождённое оружие «Пасть». Руку не занимает, владение — отдельная семья.',
            traitSpec103([['type' => 'item', 'item_code' => 'maw', 'quantity' => 1]], $one),
            $traitKeywords,
        ),
        'natural-horns' => traitCard103(
            'Рога',
            'Рога на голове: врождённое оружие «Рога», один предмет на пару. Непредназначенные для рогов шлемы '
                . 'носить нельзя.',
            traitSpec103([['type' => 'item', 'item_code' => 'horns', 'quantity' => 1]], $one),
            $traitKeywords,
        ),
        'natural-claws' => traitCard103(
            'Когти',
            'Когти вместо ногтей: по одному оружию «Когти» на каждую руку. Рука с когтями даёт помеху оружию, '
                . 'удерживаемому в ней.',
            traitSpec103([['type' => 'item', 'item_code' => 'claws', 'quantity' => 2]], $one),
            $traitKeywords,
        ),
        'natural-tail' => traitCard103(
            'Тяжёлый хвост',
            'Драконий хвост от копчика — врождённое оружие «Тяжёлый хвост».',
            traitSpec103([['type' => 'item', 'item_code' => 'tail', 'quantity' => 1]], $one),
            $traitKeywords,
        ),
        'natural-wings' => traitCard103(
            'Крылья',
            'Крылья из-за спины: по предмету «Крыло» на каждое крыло. Доступ к навыку «Полёт», сам полёт '
                . 'и безопасное падение — текстом.',
            traitSpec103([['type' => 'item', 'item_code' => 'wing', 'quantity' => 2]], $one),
            $traitKeywords,
            'Полёт и безопасное падение не реализованы: механики полёта нет.',
        ),
        'fire-resistance' => traitCard103(
            'Сопротивление огню 5',
            'Сопротивление урону огнём 5 от врождённой природы тела. Складывается с доспехом и другими источниками.',
            traitSpec103([
                [
                    'type' => 'resistance',
                    'damage_type_code' => 'fire',
                    'value' => dimension103(5),
                    'source_code' => 'innate',
                    'permanent' => true,
                ],
            ], $one),
            $traitKeywords,
        ),
        'dragon-visage' => traitCard103(
            'Драконий лик',
            'Драконьи черты лица увеличивают привлекательность для драконидов на 1, вплоть до 2. Социального '
                . 'механизма привлекательности нет — эффект текстовый.',
            traitSpec103([], $one),
            $traitKeywords,
            'Привлекательность и социальные проверки не реализованы: эффект только в описании.',
        ),
        'hidden-claws' => traitCard103(
            'Скрывающиеся когти',
            'Когти втягиваются в пальцы: оружие в руке с когтями не получает помеху. Пока штраф когтей не '
                . 'реализован, эффект остаётся текстовым.',
            traitSpec103([], $one),
            $traitKeywords,
            'Механика не реализована: штраф «оружие в руке с когтями» и его снятие делаются парой в G9.',
        ),
        'dragon-maw' => traitCard103(
            'Драконья пасть',
            'Сила удара пасти +2. Увечья пасти проходят в 5 раз быстрее.',
            traitSpec103([
                [
                    'type' => 'item_modification',
                    'item_code' => 'maw',
                    'modifier_code' => 'dragon-maw-strength',
                    'permanent' => true,
                ],
            ], $one),
            $traitKeywords,
            'Ускорение заживления увечий пасти — текстом: срок увечья хранится в healTotal/healUnit, а травмы '
                . 'пасти по старым правилам текстовые. Примитив duration не вводится.',
        ),
        'sharp-claws' => traitCard103(
            'Острые когти',
            'Пробитие когтей +1 от материала.',
            traitSpec103([
                [
                    'type' => 'item_modification',
                    'item_code' => 'claws',
                    'modifier_code' => 'sharp-claws-penetration',
                    'permanent' => true,
                ],
            ], $one),
            $traitKeywords,
        ),
        'piercing-horns' => traitCard103(
            'Пронзающие рога',
            'Пробитие рогов +1 от материала.',
            traitSpec103([
                [
                    'type' => 'item_modification',
                    'item_code' => 'horns',
                    'modifier_code' => 'piercing-horns-penetration',
                    'permanent' => true,
                ],
            ], $one),
            $traitKeywords,
        ),
        'flexible-scales' => traitCard103(
            'Гибкая чешуя',
            'Поверх кожи растёт гибкая чешуя: 1 защита от чешуи с надёжностью 10. Складывается с доспехами.',
            traitSpec103([['type' => 'item', 'item_code' => 'scales', 'quantity' => 1]], $one),
            $traitKeywords,
        ),
        'perfect-attention' => traitCard103(
            'Совершенная Внимательность X',
            '+X к Внимательности. X — от 1 до 6. Стоимость: 1 ОС за каждую единицу X.',
            traitSpec103(
                [
                    [
                        'type' => 'characteristic_modify',
                        'characteristic_code' => 'attention',
                        'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                        'source_code' => 'innate',
                        'permanent' => true,
                    ],
                ],
                ['os' => ['kind' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1]],
                [
                    [
                        'code' => 'x',
                        'label' => 'X',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 1,
                        'min' => 1,
                        'max' => 6,
                    ],
                ],
            ),
            $traitKeywords,
        ),
        'scales' => [
            'type' => 'item',
            'name' => 'Чешуя',
            'description' => 'Гибкая драконья чешуя поверх кожи: 1 защита с надёжностью 10. Складывается с доспехом.',
            'keywords' => [$keywords['armor-item'], $keywords['item-section-natural']],
            'spec' => [
                'category' => 'equipment',
                'cost_gm' => null,
                'weight' => null,
                'innate' => true,
                'inventory_visible' => false,
                'special_rule_codes' => [],
                'armor' => [
                    'defense_slots' => [
                        [
                            'defense' => dimension103(1),
                            'durability' => 10,
                            'source_code' => 'scales-source',
                        ],
                    ],
                    'resistance_slots' => [],
                    'characteristic_limits' => [],
                ],
            ],
            'note' => '',
        ],
        'scales-source' => [
            'type' => 'source',
            'name' => 'Чешуя',
            'description' => 'Источник защиты и модификаторов от врождённой чешуи.',
            'keywords' => [],
            'spec' => [],
            'note' => '',
        ],
        'dragon-maw-strength' => modifierCard103(
            'Драконья пасть',
            'maw',
            'Сила удара пасти +2.',
            [
                'type' => 'action_strength',
                'field' => 'strength',
                'characteristic_code' => 'strength',
                'delta' => 2,
                'profiles' => ['strike'],
            ],
        ),
        'sharp-claws-penetration' => modifierCard103(
            'Острые когти',
            'claws',
            'Пробитие когтей +1 от материала.',
            [
                'type' => 'action_strength',
                'field' => 'penetration',
                'delta' => 1,
                'profiles' => ['strike'],
                'source_code' => 'material',
            ],
        ),
        'piercing-horns-penetration' => modifierCard103(
            'Пронзающие рога',
            'horns',
            'Пробитие рогов +1 от материала.',
            [
                'type' => 'action_strength',
                'field' => 'penetration',
                'delta' => 1,
                'profiles' => ['strike'],
                'source_code' => 'material',
            ],
        ),
    ];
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
function currentCatalog103(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещениями G1b.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, array{0: string, 1: int}> $targets Карточка => секция и порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function bodyCatalog103(RuleSpaceCatalog $catalog, array $targets): RuleSpaceCatalog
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
    'trait' => keywordId103($keywords, 'trait', 'Черта'),
    'racial' => keywordId103($keywords, 'racial', 'Расовая'),
    'armor-item' => keywordId103($keywords, 'armor-item', 'Доспех'),
    'item-section-natural' => keywordId103($keywords, 'item-section-natural', 'Естественное'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

foreach (bodyRules103($keywordIds) as $code => $rule) {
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
        $rule['note'] !== '' ? $rule['note'] : 'Карточка линии Грогхаар (G1b).',
    ));
}

$catalog = currentCatalog103($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $targets = [
        'natural-maw' => ['abilities-innate-individual', 3200],
        'natural-horns' => ['abilities-innate-individual', 3201],
        'natural-claws' => ['abilities-innate-individual', 3202],
        'natural-tail' => ['abilities-innate-individual', 3203],
        'natural-wings' => ['abilities-innate-individual', 3204],
        'fire-resistance' => ['abilities-innate-individual', 3205],
        'dragon-visage' => ['abilities-innate-individual', 3206],
        'hidden-claws' => ['abilities-innate-individual', 3207],
        'dragon-maw' => ['abilities-innate-individual', 3208],
        'sharp-claws' => ['abilities-innate-individual', 3209],
        'piercing-horns' => ['abilities-innate-individual', 3210],
        'flexible-scales' => ['abilities-innate-individual', 3211],
        'perfect-attention' => ['abilities-innate-individual', 3212],
        'scales' => ['items-equipment-armor', 902],
        'scales-source' => ['basic-sources', 54000],
        'dragon-maw-strength' => ['items-other', 37300],
        'sharp-claws-penetration' => ['items-other', 37301],
        'piercing-horns-penetration' => ['items-other', 37302],
    ];
    $catalog = bodyCatalog103($catalog, $targets);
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
