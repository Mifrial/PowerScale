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
    fwrite(STDOUT, "php tools/rule-migrate-131.php [--space=13] [--from=130] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 130);
$to = $from + 1;
$commit = isset($options['commit']);

const MAIM_CODE_131 = 'maim';
const CHECK_INJURY_CODE_131 = 'check-injury';
const CHECK_DEATH_CODE_131 = 'check-death';
const DEAD_CODE_131 = 'dead';
const LETHAL_FAILURE_131 = 8;
const CHECK_DEATH_NAME_131 = 'Проверка на смерть';
const DEAD_NAME_131 = 'Мёртв';
const CHECK_DEATH_DESCRIPTION_131 = 'Проверка на смерть от смертельного увечья: 4к6 против силы раны. '
    . 'Провал означает смерть.';
const DEAD_DESCRIPTION_131 = 'Маркер смерти. Действия мёртвого блокируются гейтами, ОД не восстанавливаются.';
const MAIM_DEATH_LABEL_131 = 'Смертельное увечье проверяется на смерть.';

/**
 * Тело `maim` с проверкой смерти и порогом смертельного провала.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function maimBody131(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $thresholds = $spec['maim_thresholds'] ?? null;
    if (!is_array($thresholds)) {
        $thresholds = [];
    }

    $thresholds['lethal_failure'] = LETHAL_FAILURE_131;
    $spec['maim_thresholds'] = $thresholds;
    $spec['death_check_code'] = CHECK_DEATH_CODE_131;

    $description = $record->getDescription();
    if (!str_contains($description, MAIM_DEATH_LABEL_131)) {
        $description = rtrim($description) . ' ' . MAIM_DEATH_LABEL_131;
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $description,
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    );
}

/**
 * Тело `check-death`; механики броска копируются с `check-injury`.
 *
 * @param array<int, array<string, mixed>> $mechanics Механики проверки увечья.
 *
 * @return RuleVersionBody Тело.
 */
function checkDeathBody131(array $mechanics): RuleVersionBody
{
    return new RuleVersionBody(
        'check',
        CHECK_DEATH_NAME_131,
        CHECK_DEATH_DESCRIPTION_131,
        [
            'allowed_modes' => 'solo',
            'dialog_launch' => false,
            'difficulty_input' => ['kind' => 'none', 'state_code' => ''],
            'attached_rule_codes' => ['rule-6-and-1', 'advantages'],
            'roll_pool' => ['dice_count' => 4, 'size' => 0],
        ],
        [],
        $mechanics,
        'ready',
        '',
    );
}

/**
 * Тело `dead`: флаг смерти с нулевым лимитом ОД.
 *
 * @return RuleVersionBody Тело.
 */
function deadBody131(): RuleVersionBody
{
    return new RuleVersionBody(
        'state',
        DEAD_NAME_131,
        DEAD_DESCRIPTION_131,
        [
            'value_type' => 'flag',
            'aggregation' => 'max',
            'death' => true,
            'icon_code' => 'mdi-skull',
            'effects' => [[
                'type' => 'resource_limit_set',
                'resource_code' => 'action-points',
                'value' => 0,
            ]],
        ],
        [],
        [],
        'ready',
        '',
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
function currentCatalog131(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Каталог с размещением новых карточек рядом с исходными.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function catalogWithDeath131(RuleSpaceCatalog $catalog): RuleSpaceCatalog
{
    $placements = [];
    $placed = [];
    $sections = [];
    $samples = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
        $section = $placement->getSectionCode();
        $sections[$section] = max($sections[$section] ?? 0, $placement->getSortOrder());
        $samples[$placement->getRuleCode()] = $section;
    }

    $add = static function (string $code, string $sample) use (&$placements, &$placed, &$sections, $samples): void {
        if (isset($placed[$code]) || !isset($samples[$sample])) {
            return;
        }

        $section = $samples[$sample];
        $sections[$section] = ($sections[$section] ?? 0) + 1;
        $placements[] = new RuleSpaceCatalogPlacement($code, $section, $sections[$section]);
        $placed[$code] = true;
    };

    $add(CHECK_DEATH_CODE_131, CHECK_INJURY_CODE_131);
    $add(DEAD_CODE_131, MAIM_CODE_131);

    return RuleSpaceCatalog::fromParts($catalog->getSections(), $placements);
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$slice = $spaces->getRevision($spaceId, $from);
$records = [];
foreach ($slice->getItems() as $record) {
    $records[$record->getCode()] = $record;
}

$injury = $records[CHECK_INJURY_CODE_131] ?? null;
if (!$injury instanceof RuleVersionRecord) {
    fwrite(STDERR, "В ревизии нет карточки " . CHECK_INJURY_CODE_131 . "\n");
    exit(2);
}

$entries = [];
$stats = [
    'changed' => [],
    'added' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $body = $code === MAIM_CODE_131 ? maimBody131($record) : null;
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

$newBodies = [
    CHECK_DEATH_CODE_131 => checkDeathBody131($injury->getMechanics()),
    DEAD_CODE_131 => deadBody131(),
];
foreach ($newBodies as $code => $body) {
    if (isset($records[$code])) {
        continue;
    }

    $read = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = $code;
    $entries[] = RuleCommitEntry::put($code, $body);
}

$catalog = currentCatalog131($locator, $spaceId, $stats['errors']);
$catalog = $catalog === null ? null : catalogWithDeath131($catalog);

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
