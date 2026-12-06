<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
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
    fwrite(STDOUT, "php tools/rule-migrate-112.php [--space=13] [--from=111] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 111);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Технические обёртки-ступени Дарграна Блюта, которые заменяются ссылкой расы.
 */
const WRAPPERS_112 = [
    'dragon-blood-shvach',
    'dragon-blood-darhat',
    'dragon-blood-arghat',
];

/**
 * Покупные ссылки по уровням дерева.
 *
 * @return array<string, array<int, string>> Код уровня => коды способностей.
 */
function purchases112(): array
{
    return [
        'draconids' => [
            'natural-maw',
            'dragon-maw',
            'natural-claws',
            'sharp-claws',
            'hidden-claws',
            'natural-tail',
            'perfect-attention',
        ],
        'groghaar' => [
            'flexible-scales',
            'dragon-armor',
            'piercing-horns',
            'dragon-horns',
            'groghaar-horns-power',
            'groghaar-horns-advantage',
            'fire-resistance',
        ],
        'groghaar-arghat' => ['natural-wings', 'dragon-wings'],
        'groghaar-darhat' => ['natural-wings', 'dragon-wings'],
    ];
}

/**
 * Автоматические ссылки, которые добавляются вместо обёрток.
 *
 * @return array<string, array<int, array<string, mixed>>> Код уровня => ссылки.
 */
function automatic112(): array
{
    return [
        'groghaar-arghat' => [
            [
                'ability_code' => 'dragon-blood',
                'automatic' => true,
                'parameters' => ['x' => ['base' => 2, 'size' => 0]],
            ],
        ],
    ];
}

/**
 * Ссылки, которые снимаются с уровня.
 *
 * @return array<string, array<int, string>> Код уровня => коды способностей.
 */
function removedRefs112(): array
{
    return [
        'groghaar-arghat' => ['dragon-blood-arghat'],
        'groghaar-darhat' => ['dragon-blood-darhat'],
        'groghaar-shvach' => ['dragon-blood-shvach'],
    ];
}

/**
 * Улучшения, которым нужно требование базовой черты.
 *
 * @return array<string, string> Код улучшения => базовая способность.
 */
function requirements112(): array
{
    return [
        'hidden-claws' => 'natural-claws',
        'dragon-maw' => 'natural-maw',
        'sharp-claws' => 'natural-claws',
        'piercing-horns' => 'natural-horns',
        'dragon-wings' => 'natural-wings',
        'dragon-horns' => 'natural-horns',
    ];
}

/**
 * Тело уровня с покупными и автоматическими ссылками без снятых.
 *
 * @param RuleVersionRecord $record Запись уровня.
 * @param array<int, string> $purchases Покупные коды.
 * @param array<int, string> $removed Снимаемые коды.
 * @param array<int, array<string, mixed>> $automatic Автоматические ссылки.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function raceBody112(RuleVersionRecord $record, array $purchases, array $removed, array $automatic): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    $result = [];
    $existing = [];
    $changed = false;

    foreach ($abilities as $ability) {
        if (!is_array($ability) || !is_string($ability['ability_code'] ?? null)) {
            $result[] = $ability;
            continue;
        }

        $code = $ability['ability_code'];
        if (in_array($code, $removed, true)) {
            $changed = true;
            continue;
        }

        $result[] = $ability;
        $key = $code . (($ability['automatic'] ?? false) ? ':auto' : ':buy');
        $existing[$key] = true;
    }

    foreach ($automatic as $reference) {
        $code = is_string($reference['ability_code'] ?? null) ? $reference['ability_code'] : '';
        $key = $code . ':auto';
        if ($code === '' || isset($existing[$key])) {
            continue;
        }

        $result[] = $reference;
        $existing[$key] = true;
        $changed = true;
    }

    foreach ($purchases as $code) {
        $key = $code . ':buy';
        if (isset($existing[$key])) {
            continue;
        }

        $result[] = ['ability_code' => $code, 'automatic' => false];
        $existing[$key] = true;
        $changed = true;
    }

    if (!$changed) {
        return null;
    }

    $spec['abilities'] = array_values($result);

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
 * Тело карточки с добавленным требованием базовой черты.
 *
 * @param RuleVersionRecord $record Запись.
 * @param string $abilityCode Базовая способность.
 *
 * @return RuleVersionBody|null Тело или null, если требование уже есть.
 */
function requirementBody112(RuleVersionRecord $record, string $abilityCode): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $requirements = is_array($spec['requirements'] ?? null) ? $spec['requirements'] : [];
    $index = null;
    foreach ($requirements as $position => $block) {
        if (is_array($block) && ($block['level'] ?? null) === 1) {
            $index = $position;
            break;
        }
    }

    if ($index === null) {
        $requirements[] = ['level' => 1, 'requirements' => []];
        $index = array_key_last($requirements);
    }

    $list = is_array($requirements[$index]['requirements'] ?? null)
        ? $requirements[$index]['requirements']
        : [];
    foreach ($list as $requirement) {
        if (
            is_array($requirement)
            && ($requirement['type'] ?? null) === 'has_ability'
            && ($requirement['ability_code'] ?? null) === $abilityCode
        ) {
            return null;
        }
    }

    $list[] = ['type' => 'has_ability', 'min_level' => 1, 'ability_code' => $abilityCode];
    $requirements[$index]['requirements'] = $list;
    $spec['requirements'] = $requirements;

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
function currentCatalog112(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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

$slice = $spaces->getRevision($spaceId, $from);
$purchases = purchases112();
$automatic = automatic112();
$removedRefs = removedRefs112();
$requirements = requirements112();

$entries = [];
$records = [];
$types = [];
$stats = [
    'changed' => [],
    'removed' => [],
    'requirements' => [],
    'catalog_removed' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $types[$code] = $record->getType();
    if (in_array($code, WRAPPERS_112, true)) {
        $stats['removed'][] = $code;
        continue;
    }

    if (
        isset($purchases[$code])
        || isset($automatic[$code])
        || isset($removedRefs[$code])
        || isset($requirements[$code])
    ) {
        $records[$code] = $record;
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

foreach ($records as $code => $record) {
    $body = null;
    if (isset($purchases[$code]) || isset($automatic[$code]) || isset($removedRefs[$code])) {
        $body = raceBody112(
            $record,
            $purchases[$code] ?? [],
            $removedRefs[$code] ?? [],
            $automatic[$code] ?? [],
        );
    }

    if ($body === null && isset($requirements[$code])) {
        $body = requirementBody112($record, $requirements[$code]);
    }

    if ($body === null) {
        $stats['errors'][] = $code . ': менять нечего (повторная миграция?)';
        continue;
    }

    $read = RuleSpecs::read($record->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    if ($body->getType() === 'ability') {
        $stats['requirements'][] = $code;
    } else {
        $stats['changed'][] = $code;
    }

    $entries[] = RuleCommitEntry::put($code, $body);
}

foreach ($purchases as $level => $codes) {
    if (!isset($types[$level])) {
        $stats['errors'][] = $level . ': уровень не найден в ревизии';
    }

    foreach ($codes as $code) {
        if (!isset($types[$code])) {
            $stats['errors'][] = $level . ': способность «' . $code . '» не найдена';
        }
    }
}

foreach ($automatic as $level => $refs) {
    if (!isset($types[$level])) {
        $stats['errors'][] = $level . ': уровень не найден в ревизии';
    }

    foreach ($refs as $ref) {
        $code = is_string($ref['ability_code'] ?? null) ? $ref['ability_code'] : '';
        if ($code === '' || !isset($types[$code])) {
            $stats['errors'][] = $level . ': способность «' . $code . '» не найдена';
        }
    }
}

foreach ($requirements as $code => $abilityCode) {
    if (!isset($types[$code])) {
        $stats['errors'][] = $code . ': улучшение не найдено в ревизии';
    }

    if (!isset($types[$abilityCode])) {
        $stats['errors'][] = $code . ': базовая способность «' . $abilityCode . '» не найдена';
    }
}

$catalog = currentCatalog112($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $placements = [];
    foreach ($catalog->getPlacements() as $placement) {
        if (in_array($placement->getRuleCode(), WRAPPERS_112, true)) {
            $stats['catalog_removed'][] = $placement->getRuleCode();
            continue;
        }

        $placements[] = $placement;
    }

    $catalog = RuleSpaceCatalog::fromParts($catalog->getSections(), $placements);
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
