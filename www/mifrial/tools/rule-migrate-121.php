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
    fwrite(STDOUT, "php tools/rule-migrate-121.php [--space=13] [--from=120] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 120);
$to = $from + 1;
$commit = isset($options['commit']);

const LINEAGE_STATE_CODE_121 = 'lineage';
const DRAGON_BLOOD_CODE_121 = 'dragon-blood';
const DRACONIDS_CODE_121 = 'draconids';
const BLOOD_ENERGY_CODE_121 = 'blood-energy';
const LINEAGE_ENERGY_CODE_121 = 'lineage-energy';
const LINEAGE_SECTION_121 = 'abilities-innate-individual';
const LINEAGE_ENERGY_SORT_121 = 3229;
const BASE_LINEAGE_CODES_121 = [
    'lineage-resistance',
    'lineage-defense',
    'lineage-dexterity',
    'lineage-perception',
    'lineage-strength',
    'lineage-endurance',
    'lineage-magic',
];

/**
 * Тело состояния родословной с тиком снятия истощения.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function lineageEnergyBody121(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $catalog = is_array($spec['ticks_by_code'] ?? null) ? $spec['ticks_by_code'] : [];
    if (isset($catalog[LINEAGE_ENERGY_CODE_121])) {
        return null;
    }

    $catalog[LINEAGE_ENERGY_CODE_121] = [[
        'type' => 'state_remove',
        'target_state_code' => 'exhaustion',
        'amount' => ['type' => 'fixed', 'value' => 1],
        'per_unit' => false,
    ]];
    $spec['ticks_by_code'] = $catalog;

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
 * Тело Дарграна Блюта с базовым доступом к семи кодам.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function dragonBloodAccessBody121(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $blocks = is_array($spec['grants'] ?? null) ? $spec['grants'] : [];
    foreach ($blocks as $block) {
        if (!is_array($block)) {
            continue;
        }

        foreach (is_array($block['grants'] ?? null) ? $block['grants'] : [] as $grant) {
            if (
                is_array($grant)
                && ($grant['type'] ?? null) === 'lineage_access'
                && is_array($grant['codes'] ?? null)
                && array_values($grant['codes']) === BASE_LINEAGE_CODES_121
            ) {
                return null;
            }
        }
    }

    $blocks[] = [
        'level' => 1,
        'grants' => [[
            'type' => 'lineage_access',
            'codes' => BASE_LINEAGE_CODES_121,
            'permanent' => true,
        ]],
    ];
    $spec['grants'] = $blocks;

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
 * Раса драконидов с покупной карточкой Прилива.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function draconidsEnergyBody121(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $row) {
        if (is_array($row) && ($row['ability_code'] ?? null) === BLOOD_ENERGY_CODE_121) {
            return null;
        }
    }

    $abilities[] = ['ability_code' => BLOOD_ENERGY_CODE_121, 'automatic' => false];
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
 * Карточка «Прилив крови».
 *
 * @param array<string, int> $keywords Id признаков.
 *
 * @return array<string, mixed> Карточка.
 */
function bloodEnergyCard121(array $keywords): array
{
    return [
        'type' => 'ability',
        'name' => 'Прилив крови',
        'description' => 'Кровь возвращает силы: пока действует выбранный эффект, в конце хода снимается 1 истощение.',
        'keywords' => [$keywords['trait'], $keywords['racial']],
        'spec' => [
            'type' => 'trait',
            'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
            'requirements' => [],
            'grants' => [[
                'level' => 1,
                'grants' => [[
                    'type' => 'lineage_modify',
                    'codes' => [LINEAGE_ENERGY_CODE_121],
                    'permanent' => true,
                ]],
            ]],
            'parent_ability_code' => null,
        ],
    ];
}

/**
 * Id признака по коду или названию.
 *
 * @param IKeywords $keywords Сервис признаков.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId121(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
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
function currentCatalog121(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещением новой карточки.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param string $code Карточка.
 * @param string $section Секция.
 * @param int $sort Порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function energyCatalog121(RuleSpaceCatalog $catalog, string $code, string $section, int $sort): RuleSpaceCatalog
{
    $placements = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        if ($placement->getRuleCode() === $code) {
            return $catalog;
        }
    }

    $placements[] = new RuleSpaceCatalogPlacement($code, $section, $sort);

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
    'trait' => keywordId121($keywords, 'trait', 'Черта'),
    'racial' => keywordId121($keywords, 'racial', 'Расовая'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    if ($code === LINEAGE_STATE_CODE_121) {
        $body = lineageEnergyBody121($record);
    } elseif ($code === DRAGON_BLOOD_CODE_121) {
        $body = dragonBloodAccessBody121($record);
    } elseif ($code === DRACONIDS_CODE_121) {
        $body = draconidsEnergyBody121($record);
    } else {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    if ($body === null) {
        $stats['errors'][] = $code . ': менять нечего (повторная миграция?)';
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

if (isset($codes[BLOOD_ENERGY_CODE_121])) {
    $stats['errors'][] = BLOOD_ENERGY_CODE_121 . ': карточка уже существует в ревизии';
} else {
    $rule = bloodEnergyCard121($keywordIds);
    $read = RuleSpecs::read($rule['type'], $rule['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = BLOOD_ENERGY_CODE_121 . ': ' . $read->getShapeKey();
    }

    if ($show === BLOOD_ENERGY_CODE_121) {
        fwrite(STDOUT, json_encode($rule['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = BLOOD_ENERGY_CODE_121;
    $entries[] = RuleCommitEntry::put(BLOOD_ENERGY_CODE_121, new RuleVersionBody(
        $rule['type'],
        $rule['name'],
        $rule['description'],
        $rule['spec'],
        $rule['keywords'],
        [],
        'ready',
        '',
    ));
}

$catalog = currentCatalog121($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = energyCatalog121($catalog, BLOOD_ENERGY_CODE_121, LINEAGE_SECTION_121, LINEAGE_ENERGY_SORT_121);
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
