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
    fwrite(STDOUT, "php tools/rule-migrate-95.php [--space=13] [--from=94] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 94);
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
function currentCatalog95(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Спека записанного заклинания «Магическое укрепление».
 *
 * @return array<string, mixed> Спека.
 */
function magicReinforcementSpec95(): array
{
    return [
        'type' => 'spell',
        'spell' => [
            'power' => ['base' => 4, 'size' => -1],
            'control' => ['base' => 0, 'size' => 0],
            'duration' => [
                'type' => 'sustained',
                'action_cost' => 0,
                'power' => ['type' => 'parameter', 'parameter_code' => 'x'],
            ],
            'effects' => [[
                'type' => 'defense',
                'source_code' => 'magic-reinforcement',
                'value' => ['from' => 'sustain_power'],
            ]],
            'targeting' => 'self',
        ],
        'study' => null,
        'zones' => [],
        'grants' => [],
        'multiple' => false,
        'domain_ref' => null,
        'parameters' => [[
            'code' => 'x',
            'kind' => 'dimensional',
            'label' => 'Мощь поддержания',
            'default' => ['base' => 4, 'size' => 0],
            'min' => ['base' => 3, 'size' => -1],
            'max' => ['base' => 5, 'size' => 1],
            'resolution' => 'activation',
        ]],
        'requirements' => [],
        'action_components' => [[
            'type' => 'resource',
            'label' => 'Сотворение',
            'amount' => 2,
            'resource_code' => 'action-points',
        ]],
        'hit_resolution' => ['type' => 'none'],
        'parent_ability_code' => null,
    ];
}

/**
 * Расовый грант записи заклинания в предмет.
 *
 * @param string $itemCode Предмет.
 * @param string $spellCode Заклинание.
 *
 * @return array<string, mixed> Грант.
 */
function recordedSpellGrant95(string $itemCode, string $spellCode): array
{
    return [
        'type' => 'item_recorded_spell',
        'item_code' => $itemCode,
        'spell_code' => $spellCode,
        'permanent' => true,
    ];
}

/**
 * Спека черты-улучшения с одним грантом.
 *
 * @param int $cost Цена ОС.
 * @param array<int, array<string, mixed>> $grants Гранты.
 * @param array<int, array<string, mixed>> $requirements Требования.
 *
 * @return array<string, mixed> Спека.
 */
function traitSpec95(int $cost, array $grants, array $requirements = []): array
{
    return [
        'type' => 'trait',
        'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [$cost]]],
        'grants' => [['level' => 1, 'grants' => $grants]],
        'parameters' => [],
        'requirements' => $requirements === []
            ? []
            : [['level' => 1, 'requirements' => $requirements]],
        'parent_ability_code' => 'wood-armor',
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
function withAbility95(array $spec, string $code): array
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
function keywordId95(IKeywords $keywords, string $code, string $name): int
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

$traitKeyword = keywordId95($keywords, 'trait', 'Черта');
$racialKeyword = keywordId95($keywords, 'racial', 'Расовая');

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
        $changed = withAbility95($changed, 'magic-armor');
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
    'magic-reinforcement' => [
        'type' => 'ability',
        'name' => 'Магическое укрепление',
        'description' => 'Поддерживаемое заклинание доспеха: добавляет к защите [Силу поддержания]. '
            . 'Записано в доспех и кастуется как простейшее волшебство.',
        'spec' => magicReinforcementSpec95(),
        'keywords' => [],
        'note' => 'Запись черты magic-armor; отдельно не изучается и не продаётся.',
    ],
    'magic-armor' => [
        'type' => 'ability',
        'name' => 'Магический доспех',
        'description' => 'Доспех становится артефактом: хранит «Магическое укрепление» и открывает '
            . 'простейшее волшебство. Поддерживаемое заклинание за 2 ОД добавляет к защите '
            . '[Силу поддержания].',
        'spec' => traitSpec95(
            1,
            [
                ['type' => 'magic_path', 'path_code' => 'simple-magic', 'permanent' => true],
                recordedSpellGrant95('wood-armor-item', 'magic-reinforcement'),
            ],
            [['type' => 'has_ability', 'ability_code' => 'wood-armor', 'min_level' => 1]],
        ),
        'keywords' => [$traitKeyword, $racialKeyword],
        'note' => 'Улучшение Деревянного доспеха; записывает заклинание в wood-armor-item.',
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

$catalog = currentCatalog95($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placed[$placement->getRuleCode()] = true;
    }

    $additions = [];
    $targets = [
        'magic-armor' => ['abilities-innate-individual', 908],
        'magic-reinforcement' => ['abilities-acquired-magic-spells-other', 39601],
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

$catalog ??= currentCatalog95($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
