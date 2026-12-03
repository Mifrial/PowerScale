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
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogSection;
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
    fwrite(STDOUT, "php tools/rule-migrate-101.php [--space=13] [--from=100] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 100);
$to = $from + 1;
$commit = isset($options['commit']);

const ETHNICITY_OLD_101 = 'groghar';
const ETHNICITY_NEW_101 = 'groghaar-people';
const SPECIES_ROOT_101 = 'draconids';
const SPECIES_CLAN_101 = 'groghaar';
const SECTION_ROOT_101 = 'species-draconids';
const SECTION_CLAN_101 = 'species-groghaar';

/**
 * Признак по коду или созданная запись.
 *
 * @param IKeywords $keywords Каталог.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId101(IKeywords $keywords, string $code, string $name): int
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
function dimension101(int $base, int $size = 0): array
{
    return ['base' => $base, 'size' => $size];
}

/**
 * Профиль характеристик: 5 переопределённых + внимание/реакция средними.
 *
 * @param array<string, array<string, int>> $overrides Переопределения.
 *
 * @return array<int, array<string, mixed>> Характеристики.
 */
function characteristics101(array $overrides = []): array
{
    $codes = ['strength', 'endurance', 'dexterity', 'attention', 'reaction', 'memory', 'reasoning'];
    $result = [];
    foreach ($codes as $code) {
        $result[] = [
            'characteristic_code' => $code,
            'mode' => 'fixed',
            'base' => $overrides[$code] ?? dimension101(3),
        ];
    }

    return $result;
}

/**
 * Ссылка на способность с параметром x.
 *
 * @param string $code Код способности.
 * @param bool $automatic Автоматическая.
 * @param int|null $base Значение x.
 * @param int $size Размер x.
 *
 * @return array<string, mixed> Ссылка.
 */
function abilityRef101(string $code, bool $automatic, ?int $base = null, int $size = 0): array
{
    $ref = ['ability_code' => $code, 'automatic' => $automatic];
    if ($base !== null) {
        $ref['parameters'] = ['x' => dimension101($base, $size)];
    }

    return $ref;
}

/**
 * Карточки дерева драконидов.
 *
 * @param array<string, int> $keywords Id признаков по коду.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function draconidRules101(array $keywords): array
{
    $humanoid = $keywords['humanoid'];

    return [
        SPECIES_ROOT_101 => [
            'type' => 'species',
            'name' => 'Драконид',
            'description' => 'Древний вид потомков бога-дракона. Вырождается из поколения в поколение, '
                . 'но сохраняет драконьи черты.',
            'keywords' => [$humanoid, $keywords['draconid']],
            'spec' => [
                'parent_race_code' => null,
                'abilities' => [],
                'age_years' => [
                    ['age' => 'Младенец', 'ageStart' => 0, 'ageEnd' => 4],
                    ['age' => 'Малыш', 'ageStart' => 4, 'ageEnd' => 8],
                    ['age' => 'Ребёнок', 'ageStart' => 8, 'ageEnd' => 16],
                    ['age' => 'Подросток', 'ageStart' => 16, 'ageEnd' => 25],
                    ['age' => 'Молодой', 'ageStart' => 25, 'ageEnd' => 40],
                    ['age' => 'Взрослый', 'ageStart' => 40, 'ageEnd' => 70],
                    ['age' => 'Зрелый', 'ageStart' => 70, 'ageEnd' => 100],
                    ['age' => 'Пожилой', 'ageStart' => 100, 'ageEnd' => 150],
                ],
                'body_plan_code' => 'humanoid',
            ],
        ],
        SPECIES_CLAN_101 => [
            'type' => 'species',
            'name' => 'Грогхаар',
            'description' => 'Господствующий драконидский клан: сила и защита, полёт и магия в крови. '
                . 'Швачи в нём — низшие, аргхаты — высшие.',
            'keywords' => [$humanoid, $keywords['draconid'], $keywords['groghaar']],
            'spec' => [
                'parent_race_code' => SPECIES_ROOT_101,
                'abilities' => [],
            ],
        ],
        'groghaar-shvach' => [
            'type' => 'race',
            'name' => 'Швач',
            'description' => 'Кобольд в глазах других народов. Мал, слаб и глуп, но устойчив к проклятью '
                . 'вырождения; магия — единственный путь наверх.',
            'keywords' => [
                $humanoid,
                $keywords['draconid'],
                $keywords['groghaar'],
                $keywords['shvach'],
            ],
            'spec' => [
                'parent_race_code' => SPECIES_CLAN_101,
                'cost_os' => -10,
                'characteristics' => characteristics101([
                    'strength' => dimension101(4, -1),
                    'endurance' => dimension101(4, -1),
                    'dexterity' => dimension101(4, -1),
                    'memory' => dimension101(4, -1),
                    'reasoning' => dimension101(4, -1),
                ]),
                'abilities' => [
                    abilityRef101('magic-resistance', true, 2),
                    abilityRef101('magic-core-capacity', false, 3, 1),
                ],
            ],
        ],
        'groghaar-darhat' => [
            'type' => 'race',
            'name' => 'Дархат',
            'description' => 'Обычный драконид клана: воин и охотник. Драконьи черты докупает сам — '
                . 'это и есть вырождение.',
            'keywords' => [
                $humanoid,
                $keywords['draconid'],
                $keywords['groghaar'],
                $keywords['darhat'],
            ],
            'spec' => [
                'parent_race_code' => SPECIES_CLAN_101,
                'cost_os' => 3,
                'characteristics' => characteristics101([
                    'strength' => dimension101(4),
                    'endurance' => dimension101(4),
                    'dexterity' => dimension101(4, -1),
                ]),
                'abilities' => [
                    abilityRef101('magic-resistance', true, 1),
                    abilityRef101('magic-core-capacity', false, 3, 1),
                ],
            ],
        ],
        'groghaar-arghat' => [
            'type' => 'race',
            'name' => 'Аргхат',
            'description' => 'Высший драконид: крупнее и крепче обычного, с вшитым магическим ядром '
                . 'и полным набором драконьих черт.',
            'keywords' => [
                $humanoid,
                $keywords['draconid'],
                $keywords['groghaar'],
                $keywords['arghat'],
            ],
            'spec' => [
                'parent_race_code' => SPECIES_CLAN_101,
                'cost_os' => 16,
                'characteristics' => characteristics101([
                    'strength' => dimension101(5),
                    'endurance' => dimension101(5),
                    'dexterity' => dimension101(4, -1),
                ]),
                'abilities' => [
                    abilityRef101('magic-resistance', true, 2),
                    abilityRef101('magic-core-capacity', true, 3),
                    abilityRef101('magic-core-capacity', false, 4, 1),
                ],
            ],
        ],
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
function currentCatalog101(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с секциями и размещениями драконидов.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, string> $sections Секции: код => код карточки.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function draconidCatalog101(RuleSpaceCatalog $catalog, array $sections, array &$errors): RuleSpaceCatalog
{
    $nodes = $catalog->getSections();
    $known = [];
    foreach ($nodes as $node) {
        $known[$node->getCode()] = true;
    }

    foreach ($sections as $code => $name) {
        if (isset($known[$code])) {
            continue;
        }

        $nodes[] = new RuleSpaceCatalogSection(
            $code,
            $name,
            $code === SECTION_ROOT_101 ? 'races' : SECTION_ROOT_101,
            $code === SECTION_ROOT_101 ? 50 : 10,
            null,
        );
    }

    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $ruleCode = $placement->getRuleCode();
        if ($ruleCode === ETHNICITY_OLD_101) {
            $placements[] = new RuleSpaceCatalogPlacement(
                ETHNICITY_NEW_101,
                $placement->getSectionCode(),
                $placement->getSortOrder(),
            );
            $placed[ETHNICITY_NEW_101] = true;
            continue;
        }

        $placements[] = $placement;
        $placed[$ruleCode] = true;
    }

    $targets = [
        SPECIES_ROOT_101 => [SECTION_ROOT_101, 10],
        SPECIES_CLAN_101 => [SECTION_CLAN_101, 10],
        'groghaar-shvach' => [SECTION_CLAN_101, 20],
        'groghaar-darhat' => [SECTION_CLAN_101, 30],
        'groghaar-arghat' => [SECTION_CLAN_101, 40],
    ];
    foreach ($targets as $code => $target) {
        if (!isset($placed[$code])) {
            $placements[] = new RuleSpaceCatalogPlacement($code, $target[0], $target[1]);
        }
    }

    try {
        return RuleSpaceCatalog::fromParts($nodes, $placements);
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

$keywords = $locator->get(IKeywordContainer::class)->get(IKeywords::class);
if (!$keywords instanceof IKeywords) {
    fwrite(STDERR, "Не удалось получить сервис признаков\n");
    exit(1);
}

$keywordIds = [
    'humanoid' => keywordId101($keywords, 'humanoid', 'Гуманоид'),
    'draconid' => keywordId101($keywords, 'draconid', 'Драконид'),
    'groghaar' => keywordId101($keywords, 'groghaar', 'Грогхаар'),
    'shvach' => keywordId101($keywords, 'shvach', 'Швач'),
    'darhat' => keywordId101($keywords, 'darhat', 'Дархат'),
    'arghat' => keywordId101($keywords, 'arghat', 'Аргхат'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;

    if ($code === ETHNICITY_OLD_101) {
        $stats['renamed'][] = ETHNICITY_OLD_101 . ' → ' . ETHNICITY_NEW_101;
        $entries[] = RuleCommitEntry::put(ETHNICITY_NEW_101, new RuleVersionBody(
            $record->getType(),
            'Грогхаар',
            $record->getDescription(),
            $record->getSpecDocument(),
            $record->getKeywordIds(),
            $record->getMechanics(),
            $record->getContentStatus(),
            $record->getContentNote(),
        ));
        continue;
    }

    if (in_array($record->getType(), ['race', 'species'], true)) {
        $ids = $record->getKeywordIds();
        if (!in_array($keywordIds['humanoid'], $ids, true)) {
            $ids[] = $keywordIds['humanoid'];
            $stats['changed'][] = $code . ' (+humanoid)';
            $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
                $record->getType(),
                $record->getName(),
                $record->getDescription(),
                $record->getSpecDocument(),
                $ids,
                $record->getMechanics(),
                $record->getContentStatus(),
                $record->getContentNote(),
            ));
            continue;
        }
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

foreach (draconidRules101($keywordIds) as $code => $rule) {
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
        'Карточка линии Грогхаар (G0); точная цена и пакет черт — до балансировщика.',
    ));
}

if (!isset($codes[ETHNICITY_OLD_101])) {
    $stats['errors'][] = ETHNICITY_OLD_101 . ': народность не найдена';
}

$catalog = currentCatalog101($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = draconidCatalog101($catalog, [
        SECTION_ROOT_101 => 'Дракониды',
        SECTION_CLAN_101 => 'Грогхаар',
    ], $stats['errors']);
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
