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
    fwrite(STDOUT, "php tools/rule-migrate-120.php [--space=13] [--from=119] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 119);
$to = $from + 1;
$commit = isset($options['commit']);

const LINEAGE_STATE_CODE_120 = 'lineage';
const DRAGON_BLOOD_CODE_120 = 'dragon-blood';
const DRACONIDS_CODE_120 = 'draconids';
const LINEAGE_SECTION_120 = 'abilities-innate-individual';
const LINEAGE_MAX_CHOICES_120 = 3;
const DRAGON_BLOOD_MAX_X_120 = 3;

/**
 * Кровные черты G10.
 *
 * @param array<string, int> $keywords Id признаков.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function bloodTraits120(array $keywords): array
{
    $card = static function (string $name, string $description, array $grant, int $cost) use ($keywords): array {
        return [
            'type' => 'ability',
            'name' => $name,
            'description' => $description,
            'keywords' => [$keywords['trait'], $keywords['racial']],
            'spec' => [
                'type' => 'trait',
                'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [$cost]]],
                'requirements' => [],
                'grants' => [['level' => 1, 'grants' => [$grant + ['permanent' => true]]]],
                'parent_ability_code' => null,
            ],
        ];
    };

    return [
        'full-blood' => $card(
            'Полнокровие',
            'Кровь Дарграна Блюта густа: при активации родословной можно выбрать на один эффект больше.',
            ['type' => 'lineage_modify', 'x_add' => 1],
            2,
        ) + ['sort' => 3226],
        'strong-blood' => $card(
            'Стойкая кровь',
            'Драконья кровь держится дольше: время действия выбранных эффектов родословной удваивается.',
            ['type' => 'lineage_modify', 'n_factor' => 2],
            2,
        ) + ['sort' => 3227],
        'blood-recovery' => $card(
            'Обновление крови',
            'Кровь восстанавливается за час: откат Дарграна Блюта сокращается до 600 ходов.',
            ['type' => 'lineage_modify', 't' => 600],
            1,
        ) + ['sort' => 3228],
    ];
}

/**
 * Тело состояния родословной с потолком выбора 3.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function lineageStateBody120(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $parameters = is_array($spec['parameters'] ?? null) ? $spec['parameters'] : [];
    $changed = false;
    foreach ($parameters as $index => $parameter) {
        if (!is_array($parameter) || ($parameter['code'] ?? null) !== 'codes') {
            continue;
        }

        if (($parameter['max_choices'] ?? null) !== LINEAGE_MAX_CHOICES_120) {
            $parameters[$index]['max_choices'] = LINEAGE_MAX_CHOICES_120;
            $changed = true;
        }
    }

    if (!$changed) {
        return null;
    }

    $spec['parameters'] = $parameters;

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
 * Тело способности Дарграна Блюта с максимумом x = 3.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function dragonBloodBody120(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $parameters = is_array($spec['parameters'] ?? null) ? $spec['parameters'] : [];
    $changed = false;
    foreach ($parameters as $index => $parameter) {
        if (!is_array($parameter) || ($parameter['code'] ?? null) !== 'x') {
            continue;
        }

        if (($parameter['max'] ?? null) !== DRAGON_BLOOD_MAX_X_120) {
            $parameters[$index]['max'] = DRAGON_BLOOD_MAX_X_120;
            $changed = true;
        }
    }

    if (!$changed) {
        return null;
    }

    $spec['parameters'] = $parameters;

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
 * Раса драконидов с покупными кровными чертами.
 *
 * @param RuleVersionRecord $record Запись.
 * @param array<int, string> $codes Коды новых карточек.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function draconidsBody120(RuleVersionRecord $record, array $codes): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    $present = [];
    foreach ($abilities as $row) {
        if (is_array($row) && is_string($row['ability_code'] ?? null)) {
            $present[$row['ability_code']] = true;
        }
    }

    $changed = false;
    foreach ($codes as $code) {
        if (isset($present[$code])) {
            continue;
        }

        $abilities[] = ['ability_code' => $code, 'automatic' => false];
        $changed = true;
    }

    if (!$changed) {
        return null;
    }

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
 * Id признака по коду или названию.
 *
 * @param IKeywords $keywords Сервис признаков.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId120(IKeywords $keywords, string $code, string $name): int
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
function currentCatalog120(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещениями новых карточек.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<string, array{0: string, 1: int}> $targets Карточка => секция и порядок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function lineageCatalog120(RuleSpaceCatalog $catalog, array $targets): RuleSpaceCatalog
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
    'trait' => keywordId120($keywords, 'trait', 'Черта'),
    'racial' => keywordId120($keywords, 'racial', 'Расовая'),
];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    if ($code === LINEAGE_STATE_CODE_120) {
        $body = lineageStateBody120($record);
    } elseif ($code === DRAGON_BLOOD_CODE_120) {
        $body = dragonBloodBody120($record);
    } elseif ($code === DRACONIDS_CODE_120) {
        $body = draconidsBody120($record, ['full-blood', 'strong-blood', 'blood-recovery']);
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

$targets = [];
foreach (bloodTraits120($keywordIds) as $code => $rule) {
    if (isset($codes[$code])) {
        $stats['errors'][] = $code . ': карточка уже существует в ревизии';
        continue;
    }

    $read = RuleSpecs::read($rule['type'], $rule['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($rule['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = $code;
    $targets[$code] = [LINEAGE_SECTION_120, $rule['sort']];
    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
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

$catalog = currentCatalog120($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog && $targets !== []) {
    $catalog = lineageCatalog120($catalog, $targets);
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
