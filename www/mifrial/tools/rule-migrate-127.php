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
    fwrite(STDOUT, "php tools/rule-migrate-127.php [--space=13] [--from=126] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 126);
$to = $from + 1;
$commit = isset($options['commit']);

const LIGHTNING_STRIKE_CODE_127 = 'lightning-strike';
const LIGHTNING_STRIKE_EFFECT_127 = 'lightning-strike';
const CHAIN_ARC_EFFECT_127 = 'chain-arc';
const MAGIC_WAVE_EFFECT_127 = 'magic-wave';

/**
 * Тело «Удара молнии» с эффектом дуги на попадании прыжка.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function lightningStrikeBody127(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $vfx = is_array($spec['vfx'] ?? null) ? $spec['vfx'] : [];
    $hasCast = false;
    $hasHop = false;
    foreach ($vfx as $cue) {
        if (!is_array($cue)) {
            continue;
        }
        $effect = $cue['effect_id'] ?? null;
        $on = $cue['on'] ?? null;
        $hasCast = $hasCast || ($effect === LIGHTNING_STRIKE_EFFECT_127 && $on === 'cast');
        $hasHop = $hasHop || ($effect === CHAIN_ARC_EFFECT_127 && $on === 'hit');
    }

    if (!$hasCast) {
        $vfx[] = ['effect_id' => LIGHTNING_STRIKE_EFFECT_127, 'on' => 'cast', 'anchor' => 'target'];
    }
    if (!$hasHop) {
        $vfx[] = ['effect_id' => CHAIN_ARC_EFFECT_127, 'on' => 'hit', 'anchor' => 'target'];
    }
    if ($hasCast && $hasHop) {
        return null;
    }

    $spec['vfx'] = array_values($vfx);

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
 * Тело «Магического отклонения» с волной взрыва.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function deviationBody127(RuleVersionRecord $record): ?RuleVersionBody
{
    $mechanics = $record->getMechanics();
    $changed = false;
    foreach ($mechanics as $index => $mechanic) {
        if (!is_array($mechanic)) {
            continue;
        }

        $payload = is_array($mechanic['mechanic_payload'] ?? null) ? $mechanic['mechanic_payload'] : null;
        if ($payload === null || ($payload['type'] ?? null) !== 'spell_deviation') {
            continue;
        }

        $data = is_array($payload['data'] ?? null) ? $payload['data'] : null;
        $burst = is_array($data['burst'] ?? null) ? $data['burst'] : null;
        if ($data === null || $burst === null) {
            continue;
        }

        $vfx = is_array($burst['vfx'] ?? null) ? $burst['vfx'] : [];
        $hasWave = false;
        foreach ($vfx as $cue) {
            if (is_array($cue) && ($cue['effect_id'] ?? null) === MAGIC_WAVE_EFFECT_127 && ($cue['on'] ?? null) === 'burst') {
                $hasWave = true;
            }
        }
        if ($hasWave) {
            continue;
        }

        $vfx[] = ['effect_id' => MAGIC_WAVE_EFFECT_127, 'on' => 'burst', 'anchor' => 'caster'];
        $burst['vfx'] = array_values($vfx);
        $data['burst'] = $burst;
        $payload['data'] = $data;
        $mechanic['mechanic_payload'] = $payload;
        $mechanics[$index] = $mechanic;
        $changed = true;
    }
    if (!$changed) {
        return null;
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $record->getSpecDocument(),
        $record->getKeywordIds(),
        $mechanics,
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
function currentCatalog127(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
    $body = match ($code) {
        LIGHTNING_STRIKE_CODE_127 => lightningStrikeBody127($record),
        default => deviationBody127($record),
    };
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

$catalog = currentCatalog127($locator, $spaceId, $stats['errors']);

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
