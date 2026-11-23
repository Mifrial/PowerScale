<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Keyword\Exception\KeywordNotFoundException;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Keyword\Interface\Service\IKeywords;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogPlacement;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogSection;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceSelection;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Repository\RuleSpaceCatalogRepository;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogItemTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogSectionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceRevisionCatalogTable;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-77.php [--space=13] [--from=76] [--commit]\n");
    exit(0);
}

$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 76);
$to = $from + 1;
$commit = isset($options['commit']);

$note = 'C77 T0: дерево elves → aedo → feador → teron, способность Фэа и взносы дополнительного бюджета.';

/**
 * Разрешает id признаков, создавая недостающие только при публикации.
 *
 * @param IKeywords $keywords Сервис признаков.
 * @param array<string, string> $defs Код → имя нового признака.
 * @param bool $commit Публикация.
 * @param array<string, mixed> $stats Статистика.
 *
 * @return array<string, int> Ids признаков.
 */
function resolveKeywords(IKeywords $keywords, array $defs, bool $commit, array &$stats): array
{
    $ids = [];
    $syntheticId = 1000000;
    foreach ($defs as $code => $name) {
        try {
            $ids[$code] = $keywords->getByCode($code)->getId();
            continue;
        } catch (KeywordNotFoundException) {
            // Признак будет создан при публикации; в dry-run хватает синтетического id.
            $stats['keywords_missing'][] = $code;
        }

        if ($commit) {
            $ids[$code] = $keywords->add($code, $name);
            $stats['keywords_created'][] = $code;
            continue;
        }

        $stats['keywords_pending'][] = $code;
        $ids[$code] = $syntheticId++;
    }

    return $ids;
}

/**
 * Пакет способностей, который наследуют feador и teron.
 *
 * @return array<int, array<string, mixed>> Ссылки расовых способностей.
 */
function buildPackageAbilities(): array
{
    return [
        [
            'automatic' => true,
            'parameters' => ['x' => ['base' => 1, 'size' => 0]],
            'ability_code' => 'magic-resistance',
        ],
        [
            'automatic' => false,
            'parameters' => ['x' => ['base' => 3, 'size' => 0]],
            'ability_code' => 'magic-resistance',
        ],
        [
            'automatic' => false,
            'parameters' => ['x' => ['base' => 4, 'size' => 0]],
            'ability_code' => 'magic-core-capacity',
        ],
    ];
}

/**
 * Характеристики терона: база 3, Выносливость 4.
 *
 * @return array<int, array<string, mixed>> Строки характеристик.
 */
function buildTeronCharacteristics(): array
{
    $characteristics = [];
    foreach (['strength', 'endurance', 'dexterity', 'attention', 'reaction', 'memory', 'reasoning'] as $code) {
        $characteristics[] = [
            'base' => $code === 'endurance' ? ['base' => 4, 'size' => 0] : ['base' => 3, 'size' => 0],
            'mode' => 'fixed',
            'characteristic_code' => $code,
        ];
    }

    return $characteristics;
}

/**
 * Каталог ревизии с переименованными секциями и новой расой.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<string, true> $ruleCodes Коды состава ревизии.
 * @param array<string, mixed> $stats Статистика.
 *
 * @return RuleSpaceCatalog|null Каталог или null при ошибке.
 */
function buildTeronCatalog(mixed $locator, int $spaceId, array $ruleCodes, array &$stats): ?RuleSpaceCatalog
{
    $container = $locator->get(ISmartTableContainer::class);
    $gateway = $container->get(ISmartTableGateway::class);
    if (!$gateway instanceof ISmartTableGateway) {
        $stats['errors'][] = 'catalog: SmartTable gateway is unavailable';

        return null;
    }

    $repository = new RuleSpaceCatalogRepository(
        $gateway->open(RuleSpaceCatalogSectionTable::class)->records(),
        $gateway->open(RuleSpaceCatalogItemTable::class)->records(),
        $gateway->open(RuleSpaceRevisionCatalogTable::class)->records(),
    );
    $version = $repository->findLatestSectionVersion($spaceId);
    if ($version === null) {
        $stats['errors'][] = 'catalog: no latest section snapshot';

        return null;
    }

    $sectionNames = [
        'species-wood-elves' => ['code' => 'species-aedo', 'name' => 'Лесной эльф'],
        'species-verto' => ['code' => 'species-feador', 'name' => 'Древесный эльф'],
    ];
    $sectionRenames = [
        'species-wood-elves' => 'species-aedo',
        'species-verto' => 'species-feador',
    ];
    $ruleRenames = ['wood-elves' => 'aedo', 'verto' => 'feador'];
    $latest = $repository->getBySectionVersion($spaceId, $version);
    $sections = [];
    foreach ($latest->getSections() as $section) {
        $code = $section->getCode();
        $parent = $section->getParentCode();
        if (isset($sectionNames[$code])) {
            $stats['catalog_renamed_sections'][] = $code;
            $sections[] = new RuleSpaceCatalogSection(
                $sectionNames[$code]['code'],
                $sectionNames[$code]['name'],
                $parent !== null && isset($sectionRenames[$parent]) ? $sectionRenames[$parent] : $parent,
                $section->getSortOrder(),
                $section->getCatalogRootFor(),
            );
            continue;
        }

        $sections[] = new RuleSpaceCatalogSection(
            $code,
            $section->getName(),
            $parent !== null && isset($sectionRenames[$parent]) ? $sectionRenames[$parent] : $parent,
            $section->getSortOrder(),
            $section->getCatalogRootFor(),
        );
    }

    $sections[] = new RuleSpaceCatalogSection('species-teron', 'Терон', 'species-feador', 10, null);
    $placements = [];
    $placed = [];
    foreach ($latest->getPlacements() as $placement) {
        $ruleCode = $placement->getRuleCode();
        if (!isset($ruleCodes[$ruleCode])) {
            $stats['catalog_dropped'][] = $ruleCode;
            continue;
        }

        $sectionCode = $placement->getSectionCode();
        $newRuleCode = $ruleRenames[$ruleCode] ?? $ruleCode;
        $placements[] = new RuleSpaceCatalogPlacement(
            $newRuleCode,
            $sectionRenames[$sectionCode] ?? $sectionCode,
            $placement->getSortOrder(),
        );
        $placed[$newRuleCode] = true;
    }

    $newPlacements = [
        'aedo' => 'species-aedo',
        'feador' => 'species-feador',
        'teron' => 'species-teron',
    ];
    foreach ($newPlacements as $ruleCode => $sectionCode) {
        if (isset($placed[$ruleCode])) {
            continue;
        }

        $placements[] = new RuleSpaceCatalogPlacement($ruleCode, $sectionCode, 10);
        $stats['catalog_added'][] = $ruleCode;
    }

    try {
        return RuleSpaceCatalog::fromParts($sections, $placements);
    } catch (Throwable $exception) {
        $stats['errors'][] = 'catalog: ' . $exception->getMessage();

        return null;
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

$stats = [
    'put' => [],
    'removed' => [],
    'keywords_created' => [],
    'keywords_pending' => [],
    'catalog_renamed_sections' => [],
    'catalog_added' => [],
    'catalog_dropped' => [],
    'errors' => [],
];

$slice = $spaces->getRevision($spaceId, $from);
$records = [];
foreach ($slice->getItems() as $record) {
    $records[$record->getCode()] = $record;
}

$removedCodes = ['wood-elves', 'verto', 'arilet', 'liten', 'truul'];
foreach (['elves', ...$removedCodes] as $code) {
    if (!isset($records[$code])) {
        $stats['errors'][] = $code . ': нет в базовой ревизии';
    }
}

$keywordIds = resolveKeywords($keywords, [
    'humanoid' => 'Гуманоид',
    'elf' => 'Эльф',
    'wood-elf' => 'Лесной эльф',
    'aedo' => 'Аэдо',
    'feador' => 'Фэадор',
    'teron' => 'Терон',
], $commit, $stats);

$elvesSpec = $records['elves']->getSpecDocument();
$elvesAbilities = [];
foreach ($elvesSpec['abilities'] ?? [] as $reference) {
    if (($reference['ability_code'] ?? null) === 'keen-hearing') {
        continue;
    }

    $elvesAbilities[] = $reference;
}

$elvesAbilities[] = ['automatic' => true, 'ability_code' => 'fea'];
$elvesSpec['abilities'] = $elvesAbilities;

$feaSpec = [
    'type' => 'trait',
    'zones' => [],
    'granted_budget' => [
        'zone_code' => 'spirit',
        'total' => 2,
        'access' => [
            'magic-resistance',
            'cold-resistance',
            'dark-vision',
            'sharp-hearing',
            'excellent-hearing',
            'incredible-hearing',
            'sharp-vision',
            'excellent-vision',
            'incredible-vision',
        ],
    ],
    'requirements' => [],
    'grants' => [[
        'level' => 1,
        'grants' => [[
            'type' => 'purchase_extension',
            'ability_code' => 'magic-resistance',
            'parameter_code' => 'x',
            'zone_code' => 'spirit',
            'extra_levels' => 1,
            'per_unit' => 2,
            'permanent' => true,
        ],
        ],
    ],
    ],
    'parent_ability_code' => null,
];

$bodies = [
    'elves' => new RuleVersionBody(
        $records['elves']->getType(),
        $records['elves']->getName(),
        $records['elves']->getDescription(),
        $elvesSpec,
        $records['elves']->getKeywordIds(),
        $records['elves']->getMechanics(),
        $records['elves']->getContentStatus(),
        $records['elves']->getContentNote(),
    ),
    'aedo' => new RuleVersionBody(
        'species',
        'Лесной эльф',
        $records['wood-elves']->getDescription(),
        ['parent_race_code' => 'elves', 'abilities' => []],
        [$keywordIds['humanoid'], $keywordIds['elf'], $keywordIds['aedo']],
        [],
        'needs_work',
        $note,
    ),
    'feador' => new RuleVersionBody(
        'species',
        'Древесный эльф',
        $records['verto']->getDescription(),
        ['parent_race_code' => 'aedo', 'abilities' => buildPackageAbilities()],
        [$keywordIds['humanoid'], $keywordIds['elf'], $keywordIds['wood-elf'], $keywordIds['feador']],
        [],
        'needs_work',
        $note,
    ),
    'teron' => new RuleVersionBody(
        'race',
        'Терон',
        'Древесный эльф: 2 ОС, Стойкость 4; Сопротивление магии и врождённое магическое ядро.',
        [
            'parent_race_code' => 'feador',
            'cost_os' => 2,
            'characteristics' => buildTeronCharacteristics(),
            'abilities' => buildPackageAbilities(),
        ],
        [
            $keywordIds['humanoid'],
            $keywordIds['elf'],
            $keywordIds['wood-elf'],
            $keywordIds['feador'],
            $keywordIds['teron'],
        ],
        [],
        'needs_work',
        $note,
    ),
    'spirit' => new RuleVersionBody(
        'points',
        'Фэа',
        'Дополнительные очки Фэа для покупки карточек из меню способности Фэа.',
        [],
        [],
        [],
        'ready',
    ),
    'fea' => new RuleVersionBody(
        'ability',
        'Фэа',
        'Даёт доступ к дополнительному бюджету и продлевает покупку Сопротивления магии.',
        $feaSpec,
        [],
        [],
        'ready',
    ),
];

foreach ($bodies as $code => $body) {
    $stats['put'][] = $code;
    $read = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': spec ' . $read->getShapeKey();
    }
}

$stats['removed'] = $removedCodes;

$ruleCodes = [];
foreach ($records as $code => $record) {
    $ruleCodes[$code] = true;
}

foreach ($removedCodes as $code) {
    unset($ruleCodes[$code]);
}

foreach ($bodies as $code => $body) {
    $ruleCodes[$code] = true;
}

$catalog = buildTeronCatalog($locator, $spaceId, $ruleCodes, $stats);
if ($commit && !$catalog instanceof RuleSpaceCatalog) {
    $stats['errors'][] = 'catalog: не собран снимок для публикации';
}

$report = [
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
];
fwrite(STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== []) {
    fwrite(STDERR, "Есть ошибки; публикация остановлена.\n");
    exit(2);
}

if (!$commit) {
    exit(0);
}

$puts = [];
foreach ($bodies as $code => $body) {
    $puts[] = RuleCommitEntry::put($code, $body);
}

$selection = RuleSpaceSelection::fromParts($from, $puts, $removedCodes);
$revision = $spaces->commitSelected($spaceId, $selection, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
