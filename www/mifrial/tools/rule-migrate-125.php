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
    fwrite(STDOUT, "php tools/rule-migrate-125.php [--space=13] [--from=124] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 124);
$to = $from + 1;
$commit = isset($options['commit']);

const FIRE_BREATH_CODE_125 = 'fire-breath';
const FLAME_EXHALATION_CODE_125 = 'flame-exhalation';
const FIRE_BREATH_NAME_125 = 'Огненное дыхание';
const FLAME_EXHALATION_NAME_125 = 'Пламенный выдох';
const FIRE_BREATH_DESCRIPTION_125 = 'Выдох пламени: записывает в Пасть заклинание «Пламенный выдох» '
    . 'как простейшее волшебство. Требует Пасть.';
const FLAME_EXHALATION_DESCRIPTION_125 = 'Выдох пламени: 3 ОД, мгновенно. Требуемая мощь X, '
    . 'конус размером X ипари и X урона огнём по всем выбранным целям в конусе. '
    . 'Геометрия не проверяется — цели отмечаются вручную.';
const FIRE_BREATH_NOTE_125 = 'Черта записывает «Пламенный выдох» в Пасть; каст — Простейшее волшебство '
    . 'без Контроля (свойство пути, не заклинания).';
const FLAME_EXHALATION_NOTE_125 = 'Урон fire без ступеней опыта; если появится пиромансия — переключить keyword опыта.';
const MAGIC_REINFORCEMENT_CODE_125 = 'magic-reinforcement';

/**
 * Размерная пара.
 *
 * @param int $base База.
 * @param int $size Размер.
 *
 * @return array{base: int, size: int} Пара.
 */
function dim125(int $base, int $size = 0): array
{
    return ['base' => $base, 'size' => $size];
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
function keywordId125(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

/**
 * Спека черты «Огненное дыхание».
 *
 * @return array<string, mixed> Спека.
 */
function fireBreathTraitSpec125(): array
{
    return [
        'type' => 'trait',
        'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
        'requirements' => [[
            'level' => 1,
            'requirements' => [
                ['type' => 'has_ability', 'ability_code' => 'natural-maw', 'min_level' => 1],
            ],
        ]
        ],
        'grants' => [[
            'level' => 1,
            'grants' => [
                ['type' => 'magic_path', 'path_code' => 'simple-magic', 'permanent' => true],
                [
                    'type' => 'item_recorded_spell',
                    'item_code' => 'maw',
                    'spell_code' => FLAME_EXHALATION_CODE_125,
                    'permanent' => true,
                ],
            ],
        ]
        ],
        'parent_ability_code' => null,
    ];
}

/**
 * Спека заклинания «Пламенный выдох».
 *
 * @return array<string, mixed> Спека.
 */
function flameExhalationSpec125(): array
{
    return [
        'type' => 'spell',
        'spell' => [
            'power' => ['type' => 'parameter', 'parameter_code' => 'x'],
            'control' => dim125(3, -1),
            'duration' => ['type' => 'instant'],
            'targeting' => 'area',
            'area' => ['shape' => 'cone', 'size' => ['from' => 'power']],
            'damage' => [
                'damage_type_code' => 'fire',
                'experience_keyword_code' => '',
                'power_modify_steps' => [],
            ],
        ],
        'zones' => [],
        'grants' => [],
        'multiple' => false,
        'domain_ref' => null,
        'parameters' => [[
            'code' => 'x',
            'label' => 'X',
            'kind' => 'dimensional',
            'resolution' => 'activation',
            'default' => dim125(3, 0),
            'min' => dim125(3, -1),
        ]
        ],
        'requirements' => [],
        'hit_resolution' => ['type' => 'auto', 'rating' => 1],
        'action_components' => [
            ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 3, 'label' => 'Сотворение'],
            ['type' => 'verbal', 'note' => 'выдох воздуха'],
        ],
        'parent_ability_code' => null,
    ];
}

/**
 * Тело черты «Огненное дыхание».
 *
 * @param RuleVersionRecord $record Запись.
 * @param array<int, int> $keywordIds Признаки.
 *
 * @return RuleVersionBody Тело.
 */
function fireBreathBody125(RuleVersionRecord $record, array $keywordIds): RuleVersionBody
{
    return new RuleVersionBody(
        $record->getType(),
        FIRE_BREATH_NAME_125,
        FIRE_BREATH_DESCRIPTION_125,
        fireBreathTraitSpec125(),
        $keywordIds,
        $record->getMechanics(),
        $record->getContentStatus(),
        FIRE_BREATH_NOTE_125,
    );
}

/**
 * Тело нового заклинания «Пламенный выдох».
 *
 * @param array<int, int> $keywordIds Признаки.
 *
 * @return RuleVersionBody Тело.
 */
function flameExhalationBody125(array $keywordIds): RuleVersionBody
{
    return new RuleVersionBody(
        'ability',
        FLAME_EXHALATION_NAME_125,
        FLAME_EXHALATION_DESCRIPTION_125,
        flameExhalationSpec125(),
        $keywordIds,
        [],
        'needs_work',
        FLAME_EXHALATION_NOTE_125,
    );
}

/**
 * Тело «Магического укрепления» с минимальным контролем.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function magicReinforcementBody125(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $spell = is_array($spec['spell'] ?? null) ? $spec['spell'] : [];
    $control = ['base' => 3, 'size' => -1];
    if (($spell['control'] ?? null) === $control) {
        return null;
    }

    $spell['control'] = $control;
    $spec['spell'] = $spell;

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
function currentCatalog125(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещением нового заклинания.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function catalogWithFlame125(RuleSpaceCatalog $catalog): RuleSpaceCatalog
{
    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
    }

    if (!isset($placed[FLAME_EXHALATION_CODE_125])) {
        $placements[] = new RuleSpaceCatalogPlacement(
            FLAME_EXHALATION_CODE_125,
            'abilities-acquired-magic-spells-other',
            39602,
        );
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

$traitKeywords = [
    keywordId125($keywords, 'trait', 'Черта'),
    keywordId125($keywords, 'racial', 'Расовая'),
];
$spellKeywords = [keywordId125($keywords, 'spell', 'Заклинание')];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$stats = [
    'changed' => [],
    'added' => [],
    'errors' => [],
];
$hasFlame = false;

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if ($code === FIRE_BREATH_CODE_125) {
        $body = fireBreathBody125($record, $traitKeywords);
    } elseif ($code === FLAME_EXHALATION_CODE_125) {
        $body = flameExhalationBody125($spellKeywords);
        $hasFlame = true;
    } elseif ($code === MAGIC_REINFORCEMENT_CODE_125) {
        $body = magicReinforcementBody125($record);
        if ($body === null) {
            $entries[] = RuleCommitEntry::keep($record->getVersionId());
            continue;
        }
    } else {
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

if (!$hasFlame) {
    $body = flameExhalationBody125($spellKeywords);
    $read = RuleSpecs::read('ability', $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = FLAME_EXHALATION_CODE_125 . ': ' . $read->getShapeKey();
    }

    if ($show === FLAME_EXHALATION_CODE_125) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = FLAME_EXHALATION_CODE_125;
    $entries[] = RuleCommitEntry::put(FLAME_EXHALATION_CODE_125, $body);
}

$catalog = currentCatalog125($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = catalogWithFlame125($catalog);
}

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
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
