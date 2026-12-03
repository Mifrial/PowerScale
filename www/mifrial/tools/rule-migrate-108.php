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
    fwrite(STDOUT, "php tools/rule-migrate-108.php [--space=13] [--from=107] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 107);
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
function keywordId108(IKeywords $keywords, string $code, string $name): int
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
function dim108(int $base, int $size = 0): array
{
    return ['base' => $base, 'size' => $size];
}

/**
 * Карточки G5.
 *
 * @param array<string, int> $keywords Id признаков по коду.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function g5Rules108(array $keywords): array
{
    $one = ['os' => ['kind' => 'array', 'levels_cost' => [1]]];

    return [
        'groghaar-horns' => [
            'type' => 'ability',
            'name' => 'Рога Грогхаар',
            'description' => 'Один вариант магического дара рогов: пробитие сопротивления или преимущество '
                . 'на проверку сотворения.',
            'keywords' => [$keywords['group'], $keywords['racial']],
            'spec' => ['type' => 'group', 'selectLimit' => 1],
            'note' => 'Группа взаимоисключающих черт G5.',
        ],
        'groghaar-horns-power' => [
            'type' => 'ability',
            'name' => 'Рога Грогхаар: магическая мощь',
            'description' => 'Нерасходуемый материальный компонент. Каждый шаг улучшения повышает Требуемую '
                . 'мощь на 1 и игнорирует 2 Сопротивления магии цели.',
            'keywords' => [$keywords['trait'], $keywords['racial']],
            'spec' => [
                'type' => 'trait',
                'zones' => $one,
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'has_ability', 'ability_code' => 'natural-horns', 'min_level' => 1]],
                ]],
                'grants' => [],
                'parent_ability_code' => null,
                'group_code' => 'groghaar-horns',
                'spell_upgrade' => [
                    'action_point_delta' => 0,
                    'any_spell' => true,
                    'resistance_penetration_per_step' => 2,
                ],
            ],
            'note' => 'Член группы groghaar-horns; требует природные рога.',
        ],
        'groghaar-horns-advantage' => [
            'type' => 'ability',
            'name' => 'Рога Грогхаар: магическое превосходство',
            'description' => 'Нерасходуемый материальный компонент. Даёт преимущество на проверку сотворения; '
                . 'несколько источников не складываются.',
            'keywords' => [$keywords['trait'], $keywords['racial']],
            'spec' => [
                'type' => 'trait',
                'zones' => $one,
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'has_ability', 'ability_code' => 'natural-horns', 'min_level' => 1]],
                ]],
                'grants' => [],
                'parent_ability_code' => null,
                'group_code' => 'groghaar-horns',
                'spell_upgrade' => [
                    'action_point_delta' => 0,
                    'any_spell' => true,
                    'check_advantage' => 1,
                    'check_advantage_source' => 'groghaar-horns',
                ],
            ],
            'note' => 'Член группы groghaar-horns; требует природные рога.',
        ],
        'fire-breath' => [
            'type' => 'ability',
            'name' => 'Огненное дыхание',
            'description' => 'Выдох пламени: 3 ОД, мгновенно. Требуемая мощь X, конус размером X ипари и X урона '
                . 'огнём по всем выбранным целям в конусе. Геометрия не проверяется — цели отмечаются вручную.',
            'keywords' => [$keywords['spell'], $keywords['racial']],
            'spec' => [
                'type' => 'spell',
                'zones' => [],
                'requirements' => [],
                'grants' => [],
                'parent_ability_code' => null,
                'multiple' => true,
                'domain_ref' => 'magic-path',
                'action_components' => [
                    ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 3, 'label' => 'Сотворение'],
                    ['type' => 'verbal', 'note' => 'выдох воздуха'],
                ],
                'hit_resolution' => ['type' => 'auto', 'rating' => 1],
                'parameters' => [[
                    'code' => 'x',
                    'label' => 'X',
                    'kind' => 'dimensional',
                    'resolution' => 'activation',
                    'default' => dim108(3, 0),
                    'min' => dim108(3, -1),
                ]],
                'spell' => [
                    'power' => ['type' => 'parameter', 'parameter_code' => 'x'],
                    'control' => dim108(3, 0),
                    'duration' => ['type' => 'instant'],
                    'targeting' => 'area',
                    'area' => ['shape' => 'cone', 'size' => ['from' => 'power']],
                    'damage' => [
                        'damage_type_code' => 'fire',
                        'experience_keyword_code' => 'fire',
                        'power_modify_steps' => [],
                    ],
                ],
            ],
            'note' => 'Расовое заклинание Грогхаар; площадь без авто-геометрии.',
        ],
    ];
}

/**
 * Вид с добавленной автоматической способностью.
 *
 * @param RuleVersionRecord $record Запись.
 * @param string $abilityCode Код способности.
 *
 * @return RuleVersionBody Тело.
 */
function speciesBody108(RuleVersionRecord $record, string $abilityCode): RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && ($ability['ability_code'] ?? null) === $abilityCode) {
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
    }

    $abilities[] = ['ability_code' => $abilityCode, 'automatic' => true];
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
function currentCatalog108(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещениями G5.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, array{0: string, 1: int}> $targets Карточка => секция и порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function g5Catalog108(RuleSpaceCatalog $catalog, array $targets): RuleSpaceCatalog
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
    'trait' => keywordId108($keywords, 'trait', 'Черта'),
    'racial' => keywordId108($keywords, 'racial', 'Расовая'),
    'group' => keywordId108($keywords, 'group', 'Группа'),
    'spell' => keywordId108($keywords, 'spell', 'Заклинание'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];
$speciesRecord = null;

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
    if ($record->getCode() === 'groghaar' && $record->getType() === 'species') {
        $speciesRecord = $record;
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

if (!$speciesRecord instanceof RuleVersionRecord) {
    $stats['errors'][] = 'groghaar: вид не найден в ревизии';
}

foreach (g5Rules108($keywordIds) as $code => $rule) {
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

if ($speciesRecord instanceof RuleVersionRecord) {
    $entries[] = RuleCommitEntry::put('groghaar', speciesBody108($speciesRecord, 'fire-breath'));
    $stats['changed'][] = 'groghaar';
}

$catalog = currentCatalog108($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $targets = [
        'groghaar-horns' => ['abilities-innate-individual', 3217],
        'groghaar-horns-power' => ['abilities-innate-individual', 3218],
        'groghaar-horns-advantage' => ['abilities-innate-individual', 3219],
        'fire-breath' => ['abilities-innate-individual', 3220],
    ];
    $catalog = g5Catalog108($catalog, $targets);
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
