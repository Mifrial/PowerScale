<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Repository\RuleSpaceCatalogRepository;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogItemTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogSectionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceRevisionCatalogTable;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-79.php [--space=13] [--from=78] [--commit]\n");
    exit(0);
}

$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 78);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Берёт последний снимок каталога без изменений.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<string, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null при ошибке.
 */
function currentCatalog(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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

$stats = ['kept' => 0, 'put' => [], 'errors' => []];
$slice = $spaces->getRevision($spaceId, $from);
$fea = null;
foreach ($slice->getItems() as $record) {
    if ($record->getCode() === 'fea') {
        $fea = $record;
    }
}

if ($fea === null) {
    $stats['errors'][] = 'fea: нет в базовой ревизии';
}

$feaSpec = $fea?->getSpecDocument() ?? [];
foreach ($feaSpec['grants'] ?? [] as $level => $entry) {
    foreach ($entry['grants'] ?? [] as $index => $grant) {
        if (($grant['type'] ?? '') !== 'purchase_extension') {
            continue;
        }

        unset($feaSpec['grants'][$level]['grants'][$index]['extra_levels']);
    }
}

$feaBody = $fea === null ? null : new RuleVersionBody(
    $fea->getType(),
    $fea->getName(),
    'Душа эльфа: даёт бюджет 2 ОС в зоне Фэа. Покупки только из списка способности, без расовых ограничений.',
    $feaSpec,
    $fea->getKeywordIds(),
    $fea->getMechanics(),
    $fea->getContentStatus(),
    $fea->getContentNote(),
);

if ($feaBody !== null) {
    $read = RuleSpecs::read($feaBody->getType(), $feaBody->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = 'fea: spec ' . $read->getShapeKey();
    }

    $stats['put'][] = 'fea';
}

$entries = [];
foreach ($slice->getItems() as $record) {
    if ($record->getCode() === 'fea' && $feaBody !== null) {
        $entries[] = RuleCommitEntry::put('fea', $feaBody);
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
    $stats['kept']++;
}

$catalog = currentCatalog($locator, $spaceId, $stats['errors']);
if ($commit && !$catalog instanceof RuleSpaceCatalog) {
    $stats['errors'][] = 'catalog: не собран снимок для публикации';
}

$report = [
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
    'counts' => ['kept' => $stats['kept'], 'put' => count($stats['put']), 'entries' => count($entries)],
];
fwrite(STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== []) {
    fwrite(STDERR, "Есть ошибки; публикация остановлена.\n");
    exit(2);
}

if (!$commit) {
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
