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
    fwrite(STDOUT, "php tools/rule-migrate-104.php [--space=13] [--from=103] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 103);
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
function keywordId104(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Спека черты с фиксированной ценой.
 *
 * @param array<int, array<string, mixed>> $grants Гранты.
 * @param array<string, mixed> $zones Зоны.
 * @param array<int, array<string, mixed>> $requirements Требования.
 *
 * @return array<string, mixed> Спека.
 */
function traitSpec104(array $grants, array $zones, array $requirements = []): array
{
    return [
        'type' => 'trait',
        'zones' => $zones,
        'grants' => $grants === [] ? [] : [['level' => 1, 'grants' => $grants]],
        'parameters' => [],
        'requirements' => $requirements === []
            ? []
            : [['level' => 1, 'requirements' => $requirements]],
        'parent_ability_code' => null,
    ];
}

/**
 * Модификатор предмета.
 *
 * @param string $name Название.
 * @param array<int, string> $keywordsAll Признаки предмета.
 * @param string $text Текст эффекта.
 * @param array<int, array<string, mixed>> $operations Операции.
 *
 * @return array<string, mixed> Карточка.
 */
function modifierCard104(string $name, array $keywordsAll, string $text, array $operations): array
{
    return [
        'type' => 'item_modifier',
        'name' => $name,
        'description' => $text,
        'keywords' => [],
        'spec' => [
            'type_code' => 'racial',
            'applies' => ['keyword_all' => $keywordsAll, 'keyword_any' => [], 'keyword_none' => []],
            'price' => [
                'factor' => null,
                'add_gm' => null,
                'add_gm_per_100g' => null,
                'min_final_gm' => null,
                'by_keyword' => null,
            ],
            'effects' => [['text' => $text]],
            'operations' => $operations,
        ],
        'note' => '',
    ];
}

/**
 * Карточки G2.
 *
 * @param array<string, int> $keywords Id признаков по коду.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function g2Rules104(array $keywords): array
{
    $traitKeywords = [$keywords['trait'], $keywords['racial']];
    $one = ['os' => ['kind' => 'array', 'levels_cost' => [1]]];
    $modification = static function (string $itemCode, string $modifierCode): array {
        return [
            'type' => 'item_modification',
            'item_code' => $itemCode,
            'modifier_code' => $modifierCode,
            'permanent' => true,
        ];
    };

    return [
        'dragon-armor' => [
            'type' => 'ability',
            'name' => 'Драконий доспех',
            'description' => 'Чешуя твердеет в настоящий доспех: защита равна наибольшему из Магии и Стойкости, '
                . 'надёжность 6. Источник — доспех, поэтому с надетым доспехом не складывается: берётся сильнейший. '
                . 'Требует «Гибкую чешую».',
            'keywords' => $traitKeywords,
            'spec' => traitSpec104(
                [
                    ['type' => 'item', 'item_code' => 'dragon-armor-item', 'quantity' => 1, 'permanent' => true],
                    $modification('dragon-armor-item', 'dragon-armor-defense'),
                ],
                $one,
                [['type' => 'has_ability', 'ability_code' => 'flexible-scales', 'min_level' => 1]],
            ),
            'note' => 'Врождённый доспех; слой защиты считает модификатор предмета.',
        ],
        'dragon-armor-item' => [
            'type' => 'item',
            'name' => 'Драконий доспех',
            'description' => 'Отвердевшая драконья чешуя: защита равна наибольшему из Магии и Стойкости, надёжность 6. '
                . 'Источник — доспех.',
            'keywords' => [$keywords['armor-item'], $keywords['item-section-natural']],
            'spec' => [
                'category' => 'equipment',
                'cost_gm' => null,
                'weight' => null,
                'innate' => true,
                'special_rule_codes' => [],
                'armor' => [
                    'defense_slots' => [],
                    'resistance_slots' => [],
                    'characteristic_limits' => [],
                ],
            ],
            'note' => 'Слой защиты добавляет модификатор «Драконий доспех».',
        ],
        'dragon-armor-defense' => modifierCard104(
            'Драконий доспех',
            ['armor-item'],
            'Защита равна наибольшему из Магии и Стойкости; надёжность 6; источник — доспех.',
            [[
                'type' => 'defense_slot',
                'value' => [
                    'type' => 'max',
                    'items' => [
                        ['type' => 'characteristic', 'characteristic_code' => 'magic-power', 'modifier' => 0],
                        ['type' => 'characteristic', 'characteristic_code' => 'endurance', 'modifier' => 0],
                    ],
                ],
                'durability' => 6,
                'source_code' => 'armor',
            ]
            ],
        ),
        'dragon-wings' => [
            'type' => 'ability',
            'name' => 'Драконьи крылья',
            'description' => 'Удар крылом сильнее на 2, прочность крыла выше на 3 пункта. Полёт и безопасное падение — '
                . 'текстом: механики полёта нет.',
            'keywords' => $traitKeywords,
            'spec' => traitSpec104(
                [$modification('wing', 'dragon-wings-upgrade')],
                $one,
            ),
            'note' => 'Полёт и безопасное падение не реализованы: механики полёта нет.',
        ],
        'dragon-wings-upgrade' => modifierCard104(
            'Драконьи крылья',
            ['wing'],
            'Урон удара крылом +2; прочность +3 пункта.',
            [
                ['type' => 'action_strength', 'field' => 'damage', 'delta' => 2, 'profiles' => ['strike']],
                ['type' => 'durability', 'delta' => 3],
            ],
        ),
        'dragon-horns' => [
            'type' => 'ability',
            'name' => 'Драконьи рога',
            'description' => 'Рога растут вместе с силой магии: пробитие и прочность выше на 1 плюс размер Магии. '
                . 'Требует Магическую мощь 4.',
            'keywords' => $traitKeywords,
            'spec' => traitSpec104(
                [$modification('horns', 'dragon-horns-upgrade')],
                $one,
                [[
                    'type' => 'characteristic_value',
                    'characteristic_code' => 'magic-power',
                    'min' => ['base' => 4, 'size' => 0],
                ]
                ],
            ),
            'note' => '',
        ],
        'dragon-horns-upgrade' => modifierCard104(
            'Драконьи рога',
            ['horns'],
            'Пробитие и прочность рогов +1 плюс размер Магии.',
            [
                [
                    'type' => 'action_strength',
                    'field' => 'penetration',
                    'delta' => 1,
                    'delta_formula' => ['type' => 'characteristic_size', 'characteristic_code' => 'magic-power'],
                    'profiles' => ['strike'],
                ],
                [
                    'type' => 'durability',
                    'delta' => 1,
                    'delta_formula' => ['type' => 'characteristic_size', 'characteristic_code' => 'magic-power'],
                ],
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
function currentCatalog104(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещениями G2.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, array{0: string, 1: int}> $targets Карточка => секция и порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function g2Catalog104(RuleSpaceCatalog $catalog, array $targets): RuleSpaceCatalog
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
    'trait' => keywordId104($keywords, 'trait', 'Черта'),
    'racial' => keywordId104($keywords, 'racial', 'Расовая'),
    'armor-item' => keywordId104($keywords, 'armor-item', 'Доспех'),
    'item-section-natural' => keywordId104($keywords, 'item-section-natural', 'Естественное'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

foreach (g2Rules104($keywordIds) as $code => $rule) {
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
        $rule['note'] !== '' ? $rule['note'] : 'Карточка линии Грогхаар (G2).',
    ));
}

$catalog = currentCatalog104($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $targets = [
        'dragon-armor' => ['abilities-innate-individual', 3213],
        'dragon-wings' => ['abilities-innate-individual', 3214],
        'dragon-horns' => ['abilities-innate-individual', 3215],
        'dragon-armor-item' => ['items-equipment-armor', 903],
        'dragon-armor-defense' => ['items-other', 37303],
        'dragon-wings-upgrade' => ['items-other', 37304],
        'dragon-horns-upgrade' => ['items-other', 37305],
    ];
    $catalog = g2Catalog104($catalog, $targets);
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
