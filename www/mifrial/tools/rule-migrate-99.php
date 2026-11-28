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
    fwrite(STDOUT, "php tools/rule-migrate-99.php [--space=13] [--from=98] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 98);
$to = $from + 1;
$commit = isset($options['commit']);

const RECOVERY_ABILITY_99 = 'recovery';
const RECOVERY_SECTION_99 = 'abilities-innate-individual';
const MAIM_STATE_99 = 'maim';
const FEADOR_RACE_99 = 'feador';

/**
 * Пороги последствий увечья, вынесенные из InjuryRollService.
 *
 * @return array<string, int> Поля.
 */
function maimThresholds99(): array
{
    return [
        'lethal_sixes' => 3,
        'permanent_sixes' => 2,
        'permanent_fives' => 1,
        'disfiguring_sixes' => 2,
        'disfiguring_fours' => 1,
    ];
}

/**
 * Карточка способности «Восстанавливаемость».
 *
 * @return array<string, mixed> Spec.
 */
function recoveryAbility99(): array
{
    return [
        'type' => 'trait',
        'zones' => ['os' => ['kind' => 'array', 'levels_cost' => [1]]],
        'grants' => [[
            'level' => 1,
            'grants' => [[
                'type' => 'injury_threshold_adjust',
                'threshold' => 'permanent_fives',
                'amount' => 1,
                'permanent' => true,
            ]],
        ]],
        'parameters' => [],
        'requirements' => [],
        'parent_ability_code' => null,
    ];
}

/**
 * Добавляет пороги в карточку увечья, если их там нет.
 *
 * @param array<string, mixed> $spec Спека состояния.
 *
 * @return array<string, mixed> Спека.
 */
function withMaimThresholds99(array $spec): array
{
    if (is_array($spec['maim_thresholds'] ?? null)) {
        return $spec;
    }

    $spec['maim_thresholds'] = maimThresholds99();

    return $spec;
}

/**
 * Добавляет Восстанавливаемость в доступные способности Фэадора.
 *
 * @param array<string, mixed> $spec Спека расы.
 *
 * @return array<string, mixed> Спека.
 */
function withRecovery99(array $spec): array
{
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && ($ability['ability_code'] ?? null) === RECOVERY_ABILITY_99) {
            return $spec;
        }
    }

    $abilities[] = ['ability_code' => RECOVERY_ABILITY_99, 'automatic' => false];
    $spec['abilities'] = $abilities;

    return $spec;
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
function currentCatalog99(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function catalogWithRecovery99(RuleSpaceCatalog $catalog, array &$errors): RuleSpaceCatalog
{
    $sections = [];
    foreach ($catalog->getSections() as $section) {
        $sections[$section->getCode()] = true;
    }

    if (!isset($sections[RECOVERY_SECTION_99])) {
        $errors[] = 'catalog: нет секции ' . RECOVERY_SECTION_99;
    }

    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
    }

    if (!isset($placed[RECOVERY_ABILITY_99])) {
        $placements[] = new RuleSpaceCatalogPlacement(RECOVERY_ABILITY_99, RECOVERY_SECTION_99, 902);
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
    $spec = $record->getSpecDocument();
    $changed = $spec;
    if ($code === MAIM_STATE_99) {
        $changed = withMaimThresholds99($spec);
    } elseif ($code === FEADOR_RACE_99) {
        $changed = withRecovery99($spec);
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

if (!isset($codes[RECOVERY_ABILITY_99])) {
    $recoverySpec = recoveryAbility99();
    $read = RuleSpecs::read('ability', $recoverySpec);
    if ($read->isBroken()) {
        $stats['errors'][] = RECOVERY_ABILITY_99 . ': ' . $read->getShapeKey();
    }

    if ($show === RECOVERY_ABILITY_99) {
        fwrite(STDOUT, json_encode($recoverySpec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = RECOVERY_ABILITY_99;
    $entries[] = RuleCommitEntry::put(RECOVERY_ABILITY_99, new RuleVersionBody(
        'ability',
        'Восстанавливаемость',
        'Древесная плоть легче переносит тяжёлые раны: чтобы получить постоянное увечье, нужно на одну тяжёлую грань больше.',
        $recoverySpec,
        [136, 183],
        [],
        'needs_work',
        'Расовое улучшение Фэадора; сдвигает порог permanent_fives.',
    ));
}

if (!isset($codes[MAIM_STATE_99])) {
    $stats['errors'][] = MAIM_STATE_99 . ': состояние увечья не найдено';
}

if (!isset($codes[FEADOR_RACE_99])) {
    $stats['errors'][] = FEADOR_RACE_99 . ': раса не найдена';
}

$catalog = currentCatalog99($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = catalogWithRecovery99($catalog, $stats['errors']);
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

$catalog ??= currentCatalog99($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
