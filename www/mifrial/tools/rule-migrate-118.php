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
    fwrite(STDOUT, "php tools/rule-migrate-118.php [--space=13] [--from=117] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 117);
$to = $from + 1;
$commit = isset($options['commit']);

const FIRE_BREATH_CODE_118 = 'fire-breath';
const FIRE_BREATH_DESCRIPTION_SUFFIX_118 = ' Простейшее заклинание: записано в Пасти, кастуется через источник без Контроля. Требует Пасть.';
const FIRE_BREATH_NOTE_118 = 'Ревизия 118: fire-breath — простейшее заклинание, записано в Пасти (maw), каст без Контроля; требуется natural-maw.';

/**
 * Огненное дыхание как простое заклинание, записанное в Пасти.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function fireBreathBody118(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $spell = is_array($spec['spell'] ?? null) ? $spec['spell'] : [];
    $changed = false;

    if (($spell['control'] ?? null) !== ['base' => 0, 'size' => 0]) {
        $spell['control'] = ['base' => 0, 'size' => 0];
        $changed = true;
    }
    $spec['spell'] = $spell;

    $requirements = is_array($spec['requirements'] ?? null) ? $spec['requirements'] : [];
    $hasMaw = false;
    foreach ($requirements as $row) {
        if (!is_array($row)) {
            continue;
        }
        foreach (is_array($row['requirements'] ?? null) ? $row['requirements'] : [] as $requirement) {
            if (
                is_array($requirement)
                && ($requirement['type'] ?? null) === 'has_ability'
                && ($requirement['ability_code'] ?? null) === 'natural-maw'
            ) {
                $hasMaw = true;
            }
        }
    }
    if (!$hasMaw) {
        $requirements[] = [
            'level' => 1,
            'requirements' => [
                ['type' => 'has_ability', 'ability_code' => 'natural-maw', 'min_level' => 1],
            ],
        ];
        $changed = true;
    }
    $spec['requirements'] = $requirements;

    $grants = is_array($spec['grants'] ?? null) ? $spec['grants'] : [];
    $hasPath = false;
    $hasRecord = false;
    foreach ($grants as $row) {
        if (!is_array($row)) {
            continue;
        }
        foreach (is_array($row['grants'] ?? null) ? $row['grants'] : [] as $grant) {
            if (!is_array($grant)) {
                continue;
            }
            if (($grant['type'] ?? null) === 'magic_path' && ($grant['path_code'] ?? null) === 'simple-magic') {
                $hasPath = true;
            }
            if (
                ($grant['type'] ?? null) === 'item_recorded_spell'
                && ($grant['item_code'] ?? null) === 'maw'
                && ($grant['spell_code'] ?? null) === FIRE_BREATH_CODE_118
            ) {
                $hasRecord = true;
            }
        }
    }
    if (!$hasPath || !$hasRecord) {
        $grants[] = [
            'level' => 1,
            'grants' => [
                ['type' => 'magic_path', 'path_code' => 'simple-magic', 'permanent' => true],
                [
                    'type' => 'item_recorded_spell',
                    'item_code' => 'maw',
                    'spell_code' => FIRE_BREATH_CODE_118,
                    'permanent' => true,
                ],
            ],
        ];
        $changed = true;
    }
    $spec['grants'] = $grants;

    $description = $record->getDescription();
    if (!str_contains($description, 'записано в Пасти')) {
        $description .= FIRE_BREATH_DESCRIPTION_SUFFIX_118;
        $changed = true;
    }

    if (!$changed) {
        return null;
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $description,
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        FIRE_BREATH_NOTE_118,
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
function currentCatalog118(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
$entries = [];
$stats = [
    'changed' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if ($code !== FIRE_BREATH_CODE_118) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $body = fireBreathBody118($record);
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

$catalog = currentCatalog118($locator, $spaceId, $stats['errors']);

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
