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
    fwrite(STDOUT, "php tools/rule-migrate-92.php [--space=13] [--from=91] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 91);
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
function currentCatalog92(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
function emptyPrice92(): array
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
 * Модификатор «Волшебная кожа».
 *
 * @return array<string, mixed> Спека.
 */
function magicSkinManaSpec92(): array
{
    return [
        'type_code' => 'racial',
        'applies' => ['keyword_all' => ['armor-item'], 'keyword_any' => [], 'keyword_none' => []],
        'price' => emptyPrice92(),
        'effects' => [[
            'text' => 'Волшебная кожа: ёмкость маны 16 м.е., защита от совершенства растёт от текущего запаса, '
                . 'сопротивление магии кожи снято.',
        ]],
        'operations' => [
            ['type' => 'mana_capacity', 'set' => 16],
            [
                'type' => 'defense_slot',
                'source_code' => 'perfection',
                'durability' => 10,
                'value' => [
                    'type' => 'from_scalar',
                    'value' => [
                        'type' => 'floor_div',
                        'dividend' => ['type' => 'item_mana'],
                        'divisor' => ['type' => 'fixed', 'value' => 4],
                    ],
                ],
            ],
            [
                'type' => 'resistance',
                'damage_type_code' => 'magic-damage',
                'mode' => 'remove',
                'value' => 0,
                'source_code' => 'skin-source',
            ],
        ],
    ];
}

/**
 * Действие «Пополнение кожи».
 *
 * @return array<string, mixed> Спека.
 */
function magicSkinRefillSpec92(): array
{
    return [
        'type' => 'action',
        'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [0]]],
        'requirements' => [],
        'grants' => [],
        'parent_ability_code' => null,
        'action_components' => [[
            'type' => 'resource',
            'resource_code' => 'action-points',
            'amount' => ['type' => 'turn', 'count' => 1],
        ]],
        'action_effects' => [['type' => 'item_mana_refill', 'characteristic_code' => 'magic-power']],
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
function itemModificationGrant92(string $itemCode, string $modifierCode): array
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
function traitSpec92(int $cost, array $grants, array $requirements = []): array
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
function withAbility92(array $spec, string $code): array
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
function keywordId92(IKeywords $keywords, string $code, string $name): int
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

$traitKeyword = keywordId92($keywords, 'trait', 'Черта');
$racialKeyword = keywordId92($keywords, 'racial', 'Расовая');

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
        foreach (['magic-skin'] as $abilityCode) {
            $changed = withAbility92($changed, $abilityCode);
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
    'magic-skin-mana' => [
        'type' => 'item_modifier',
        'name' => 'Волшебная кожа',
        'description' => 'Ёмкость маны 16 и защита от запаса; сопротивление магии кожи снято.',
        'spec' => magicSkinManaSpec92(),
        'keywords' => [],
        'note' => 'Выдаётся чертой magic-skin; в шопе не продаётся.',
    ],
    'magic-skin-refill' => [
        'type' => 'ability',
        'name' => 'Пополнение кожи',
        'description' => 'За минуту кожа набирает маны на величину Магической мощи.',
        'spec' => magicSkinRefillSpec92(),
        'keywords' => [$traitKeyword, $racialKeyword],
        'note' => 'Служебная карточка: грант ability разрешает выбор, уровень не выдаёт.',
    ],
    'magic-skin' => [
        'type' => 'ability',
        'name' => 'Волшебная кожа',
        'description' => 'Кожа хранит ману до 16 м.е.; защита растёт с запасом, сопротивление магии снято.',
        'spec' => traitSpec92(
            2,
            [
                itemModificationGrant92('skin', 'magic-skin-mana'),
                ['type' => 'ability', 'ability_code' => 'magic-skin-refill', 'level' => 0, 'permanent' => true],
            ],
            [['type' => 'has_ability', 'ability_code' => 'bark-skin', 'min_level' => 1]],
        ),
        'keywords' => [$traitKeyword, $racialKeyword],
        'note' => 'Требует Одеревенелую кожу.',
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

$catalog = currentCatalog92($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placed[$placement->getRuleCode()] = true;
    }

    $additions = [];
    $targets = [
        'magic-skin-mana' => ['items-other', 903],
        'magic-skin-refill' => ['abilities-innate-individual', 906],
        'magic-skin' => ['abilities-innate-individual', 907],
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

$catalog ??= currentCatalog92($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
