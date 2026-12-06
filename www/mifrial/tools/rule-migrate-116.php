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
    fwrite(STDOUT, "php tools/rule-migrate-116.php [--space=13] [--from=115] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 115);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Карточки, переводимые с плоского `spell_upgrade` на `effects[]`.
 */
const UPGRADE_CODES_116 = [
    'careful-magic',
    'chain-lightning',
    'charge-accumulation',
    'experienced-nolomant',
    'gaze-curse',
    'magic-skin',
    'nerve-control',
    'nerve-decay',
    'nerve-transformation',
    'piercing-magic',
];

/**
 * Новые модификаторы рогов.
 */
const HORNS_MODIFIERS_116 = [
    'groghaar-horns-power-upgrade' => [
        'name' => 'Рога Грогхаар: магическая мощь',
        'description' => 'Магический инструмент: заклинание игнорирует 4 Сопротивления магии цели.',
        'effect' => ['type' => 'resistance_penetration', 'value' => 4],
    ],
    'groghaar-horns-advantage-upgrade' => [
        'name' => 'Рога Грогхаар: магическое превосходство',
        'description' => 'Магический инструмент: проверка сотворения получает 2 преимущества.',
        'effect' => ['type' => 'check_advantage', 'value' => 2, 'source' => 'groghaar-horns'],
    ],
];

/**
 * Пакет улучшения из старой плоской формы.
 *
 * @param string $code Код карточки.
 * @param array<string, mixed> $old Старая форма.
 *
 * @return array<string, mixed> Новая форма.
 */
function upgradePackage116(string $code, array $old): array
{
    $effects = [];
    $scope = ['spell' => 'any', 'path' => 'own'];
    $steps = null;

    if (($old['action_point_delta'] ?? 0) !== 0) {
        $effects[] = ['type' => 'action_points', 'value' => (int) $old['action_point_delta']];
    }

    if (isset($old['check_advantage']) && (int) $old['check_advantage'] !== 0) {
        $effect = ['type' => 'check_advantage', 'value' => (int) $old['check_advantage']];
        if (isset($old['check_advantage_source']) && $old['check_advantage_source'] !== '') {
            $effect['source'] = (string) $old['check_advantage_source'];
        }

        $effects[] = $effect;
    }

    if (isset($old['resistance_penetration_per_step'])) {
        $effects[] = [
            'type' => 'resistance_penetration',
            'value' => (int) $old['resistance_penetration_per_step'],
            'per_step' => true,
        ];
        $steps = ['required_power_per_step' => 1];
    }

    if (is_array($old['range'] ?? null)) {
        $effects[] = [
            'type' => 'range',
            'power_per_step' => (int) ($old['range']['power_per_step'] ?? 1),
            'control_base' => (int) ($old['range']['control_base'] ?? 0),
        ];
    }

    if (is_array($old['resource_spend'] ?? null)) {
        $effects[] = ['type' => 'resource_spend', ...$old['resource_spend']];
    }

    if (is_array($old['chain'] ?? null)) {
        $effects[] = ['type' => 'chain', ...$old['chain']];
    }

    if (is_array($old['charge_cap'] ?? null)) {
        $effects[] = ['type' => 'charge_cap', ...$old['charge_cap']];
    }

    if (($old['state_permanence'] ?? false) === true) {
        $effects[] = ['type' => 'state_permanence'];
    }

    $activation = count($effects) === 1 && $effects[0]['type'] === 'charge_cap' ? 'passive' : 'cast';
    $keywords = array_values(array_filter(
        is_array($old['keyword_codes'] ?? null) ? $old['keyword_codes'] : [],
        static fn (mixed $value): bool => is_string($value) && $value !== '',
    ));
    if ($keywords !== []) {
        $scope['keywords'] = $keywords;
    }

    if (($old['any_spell'] ?? false) === true) {
        $scope['spell'] = 'any';
        $scope['path'] = 'any';
    } elseif (isset($old['parent_ability_code']) && $old['parent_ability_code'] !== null) {
        $scope['spell'] = 'parent';
    }

    if (($old['any_path'] ?? false) === true) {
        $scope['path'] = 'any';
    }

    if ($code === 'chain-lightning') {
        $scope = ['spell' => 'parent', 'path' => 'own'];
    }

    if ($code === 'charge-accumulation') {
        $scope = ['spell' => 'parent', 'path' => 'any'];
    }

    $package = ['activation' => $activation, 'effects' => $effects, 'scope' => $scope];
    if ($steps !== null) {
        $package['steps'] = $steps;
    }

    return $package;
}

/**
 * Тело переведённой карточки улучшения.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если уже переведена.
 */
function upgradeBody116(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $old = $spec['spell_upgrade'] ?? null;
    if (!is_array($old) || array_key_exists('effects', $old)) {
        return null;
    }

    $spec['parent_ability_code'] = $spec['parent_ability_code'] ?? null;
    $spec['spell_upgrade'] = upgradePackage116($record->getCode(), [
        ...$old,
        'parent_ability_code' => $spec['parent_ability_code'],
    ]);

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
 * Черта рогов: грант модификатора вместо spell_upgrade.
 *
 * @param RuleVersionRecord $record Запись.
 * @param string $modifierCode Код модификатора.
 * @param string $description Новое описание.
 *
 * @return RuleVersionBody|null Тело или null, если уже переведена.
 */
function hornsTraitBody116(RuleVersionRecord $record, string $modifierCode, string $description): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $grants = is_array($spec['grants'] ?? null) ? $spec['grants'] : [];
    $hasGrant = false;
    foreach ($grants as $block) {
        foreach (is_array($block['grants'] ?? null) ? $block['grants'] : [] as $grant) {
            if (
                is_array($grant)
                && ($grant['type'] ?? null) === 'item_modification'
                && ($grant['modifier_code'] ?? null) === $modifierCode
            ) {
                $hasGrant = true;
            }
        }
    }

    if ($hasGrant && !isset($spec['spell_upgrade']) && $record->getDescription() === $description) {
        return null;
    }

    $added = false;
    foreach ($grants as $index => $block) {
        if (!is_array($block) || ($block['level'] ?? null) !== 1) {
            continue;
        }

        $list = is_array($block['grants'] ?? null) ? $block['grants'] : [];
        $list[] = [
            'type' => 'item_modification',
            'item_code' => 'horns',
            'modifier_code' => $modifierCode,
        ];
        $grants[$index]['grants'] = $list;
        $added = true;
        break;
    }

    if (!$added) {
        $grants[] = [
            'level' => 1,
            'grants' => [
                [
                    'type' => 'item_modification',
                    'item_code' => 'horns',
                    'modifier_code' => $modifierCode,
                ],
            ],
        ];
    }

    $spec['grants'] = $grants;
    unset($spec['spell_upgrade']);

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $description,
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        'Рога — магический инструмент: эффект даёт предмет-модификатор, а не улучшение каста.',
    );
}

/**
 * Предмет рогов: признак инструмента.
 *
 * @param RuleVersionRecord $record Запись.
 * @param int $keywordId Признак `spell-instrument`.
 *
 * @return RuleVersionBody|null Тело или null, если уже размечен.
 */
function hornsItemBody116(RuleVersionRecord $record, int $keywordId): ?RuleVersionBody
{
    $ids = $record->getKeywordIds();
    $description = $record->getDescription();
    $hasKeyword = in_array($keywordId, $ids, true);
    $hasText = str_contains($description, 'Магический инструмент');
    if ($hasKeyword && $hasText) {
        return null;
    }

    if (!$hasKeyword) {
        $ids[] = $keywordId;
    }

    if (!$hasText) {
        $description = rtrim($description) . "\n\nМагический инструмент.";
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $description,
        $record->getSpecDocument(),
        $ids,
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    );
}

/**
 * Тело нового модификатора рогов.
 *
 * @param array<string, mixed> $definition Описание.
 *
 * @return RuleVersionBody Тело.
 */
function hornsModifierBody116(array $definition): RuleVersionBody
{
    return new RuleVersionBody(
        'item_modifier',
        $definition['name'],
        $definition['description'],
        [
            'type_code' => 'racial',
            'applies' => ['keyword_all' => ['horns'], 'keyword_any' => [], 'keyword_none' => []],
            'price' => [],
            'effects' => [['text' => $definition['description']]],
            'operations' => [['type' => 'spell_effect', 'effect' => $definition['effect']]],
        ],
        [],
        [],
        'ready',
        'Модификатор рогов как магического инструмента.',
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
function currentCatalog116(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$keywords = $locator->get(IKeywordContainer::class)->get(IKeywords::class);
if (!$keywords instanceof IKeywords) {
    fwrite(STDERR, "Не удалось получить каталог признаков\n");
    exit(1);
}

try {
    $instrumentKeywordId = $keywords->getByCode('spell-instrument')->getId();
} catch (KeywordNotFoundException) {
    $instrumentKeywordId = $commit
        ? $keywords->add('spell-instrument', 'Магический инструмент', 'Предмет можно выбрать инструментом при сотворении.')
        : 999999;
}

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$present = [];
$stats = [
    'changed' => [],
    'added' => [],
    'catalog' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $present[$code] = true;
    $body = null;
    if (in_array($code, UPGRADE_CODES_116, true)) {
        $body = upgradeBody116($record);
    } elseif ($code === 'groghaar-horns-power') {
        $body = hornsTraitBody116(
            $record,
            'groghaar-horns-power-upgrade',
            'Нерасходуемый материальный компонент и магический инструмент. Если сотворять через рога, заклинание игнорирует 4 Сопротивления магии цели.',
        );
    } elseif ($code === 'groghaar-horns-advantage') {
        $body = hornsTraitBody116(
            $record,
            'groghaar-horns-advantage-upgrade',
            'Нерасходуемый материальный компонент и магический инструмент. Если сотворять через рога, проверка сотворения получает 2 преимущества.',
        );
    } elseif ($code === 'horns') {
        $body = hornsItemBody116($record, $instrumentKeywordId);
    }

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

$addedModifiers = [];
foreach (HORNS_MODIFIERS_116 as $code => $definition) {
    if (isset($present[$code])) {
        continue;
    }

    $body = hornsModifierBody116($definition);
    $read = RuleSpecs::read('item_modifier', $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = $code;
    $addedModifiers[] = $code;
    $entries[] = RuleCommitEntry::put($code, $body);
}

$catalog = currentCatalog116($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog && $addedModifiers !== []) {
    $placements = $catalog->getPlacements();
    $placed = [];
    $sort = 0;
    foreach ($placements as $placement) {
        $placed[$placement->getRuleCode()] = true;
        if ($placement->getSectionCode() === 'items-other') {
            $sort = max($sort, $placement->getSortOrder());
        }
    }

    foreach ($addedModifiers as $code) {
        if (isset($placed[$code])) {
            continue;
        }

        $sort += 1;
        $placements[] = new RuleSpaceCatalogPlacement($code, 'items-other', $sort);
        $stats['catalog'][] = $code . ': items-other/' . $sort;
    }

    $catalog = RuleSpaceCatalog::fromParts($catalog->getSections(), $placements);
}

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'keyword' => $instrumentKeywordId,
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
