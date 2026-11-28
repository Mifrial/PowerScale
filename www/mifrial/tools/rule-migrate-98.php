<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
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
    fwrite(STDOUT, "php tools/rule-migrate-98.php [--space=13] [--from=97] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 97);
$to = $from + 1;
$commit = isset($options['commit']);

const NODULES_ABILITY_98 = 'body-nodules';
const NODULES_MODIFIER_98 = 'body-nodules-hands';
const NODULES_ABILITY_SECTION_98 = 'abilities-innate-individual';
const NODULES_MODIFIER_SECTION_98 = 'items-other';

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog98(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Карточка способности «Наросты».
 *
 * @return array<string, mixed> Spec.
 */
function nodulesAbility98(): array
{
    return [
        'type' => 'trait',
        'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
        'grants' => [[
            'level' => 1,
            'grants' => [[
                'type' => 'item_modification',
                'item_code' => 'ruka',
                'modifier_code' => NODULES_MODIFIER_98,
                'permanent' => true,
            ]],
        ]],
        'parameters' => [],
        'requirements' => [[
            'level' => 1,
            'requirements' => [[
                'type' => 'has_ability',
                'ability_code' => 'wood-armor',
                'min_level' => 1,
            ]],
        ]],
        'parent_ability_code' => 'wood-armor',
    ];
}

/**
 * Модификатор предмета «Наросты на руках».
 *
 * @return array<string, mixed> Spec.
 */
function nodulesModifier98(): array
{
    $when = ['keyword_all' => ['weapon', 'hand-unarmed'], 'keyword_any' => [], 'keyword_none' => []];

    return [
        'price' => [
            'add_gm' => null,
            'factor' => null,
            'by_keyword' => null,
            'min_final_gm' => null,
            'add_gm_per_100g' => null,
        ],
        'applies' => $when,
        'effects' => [[
            'text' => 'Наросты на руках: минимальная сила +2, урон природной атаки +1, блокирование +5.',
        ]],
        'type_code' => 'racial',
        'operations' => [
            [
                'type' => 'min_strength',
                'when' => $when,
                'delta' => 2,
                'source_code' => 'perfection',
            ],
            [
                'type' => 'action_strength',
                'when' => $when,
                'field' => 'damage',
                'delta' => 1,
                'profiles' => ['strike'],
                'damage_type_codes' => [],
                'source_code' => 'perfection',
            ],
            [
                'type' => 'block',
                'when' => $when,
                'add' => 5,
                'source_code' => 'perfection',
            ],
        ],
    ];
}

/**
 * Добавляет Наросты в доступные способности Терона, если их там нет.
 *
 * @param array<string, mixed> $spec Спека расы.
 *
 * @return array<string, mixed> Спека.
 */
function withNodules98(array $spec): array
{
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && ($ability['ability_code'] ?? null) === NODULES_ABILITY_98) {
            return $spec;
        }
    }

    $abilities[] = ['ability_code' => NODULES_ABILITY_98, 'automatic' => false];
    $spec['abilities'] = $abilities;

    return $spec;
}

/**
 * Каталог с размещениями новых карточек.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function catalogWithNodules98(RuleSpaceCatalog $catalog, array &$errors): RuleSpaceCatalog
{
    $sections = [];
    foreach ($catalog->getSections() as $section) {
        $sections[$section->getCode()] = true;
    }

    foreach ([NODULES_ABILITY_SECTION_98, NODULES_MODIFIER_SECTION_98] as $code) {
        if (!isset($sections[$code])) {
            $errors[] = 'catalog: нет секции ' . $code;
        }
    }

    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
    }

    if (!isset($placed[NODULES_ABILITY_98])) {
        $placements[] = new RuleSpaceCatalogPlacement(NODULES_ABILITY_98, NODULES_ABILITY_SECTION_98, 909);
    }

    if (!isset($placed[NODULES_MODIFIER_98])) {
        $placements[] = new RuleSpaceCatalogPlacement(NODULES_MODIFIER_98, NODULES_MODIFIER_SECTION_98, 903);
    }

    try {
        return RuleSpaceCatalog::fromParts($catalog->getSections(), $placements);
    } catch (Throwable $exception) {
        $errors[] = 'catalog: ' . $exception->getMessage();

        return $catalog;
    }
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
    if ($code !== 'teron') {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $spec = $record->getSpecDocument();
    $changed = withNodules98($spec);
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

$newCards = [
    NODULES_ABILITY_98 => [
        'type' => 'ability',
        'name' => 'Наросты',
        'description' => 'Древесные наросты на руках: удар тяжелее, блок крепче, но рука требует больше Силы.',
        'spec' => nodulesAbility98(),
        'keywords' => [136, 183],
        'note' => 'Улучшение Деревянного доспеха; модификатор на руки ruka.',
    ],
    NODULES_MODIFIER_98 => [
        'type' => 'item_modifier',
        'name' => 'Наросты на руках',
        'description' => 'Древесные наросты на руках Терона.',
        'spec' => nodulesModifier98(),
        'keywords' => [],
        'note' => 'Выдаётся чертой body-nodules; в шопе не продаётся.',
    ],
];

foreach ($newCards as $code => $card) {
    if (isset($codes[$code])) {
        continue;
    }

    $read = RuleSpecs::read($card['type'], $card['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($card['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = $code;
    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $card['type'],
        $card['name'],
        $card['description'],
        $card['spec'],
        $card['keywords'],
        [],
        'needs_work',
        $card['note'],
    ));
}

if (!isset($codes['ruka'])) {
    $stats['errors'][] = 'ruka: предмет не найден';
}

$catalog = currentCatalog98($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = catalogWithNodules98($catalog, $stats['errors']);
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

$catalog ??= currentCatalog98($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
