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
    fwrite(STDOUT, "php tools/rule-migrate-85.php [--space=13] [--from=84] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 84);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog85(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Источник вклада «Стойкости к яду» — совершенство, а не врождённость.
 *
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function withPoisonResistance85(array $spec): array
{
    $grants = is_array($spec['grants'] ?? null) ? $spec['grants'] : [];
    foreach ($grants as $levelIndex => $entry) {
        if (!is_array($entry) || !is_array($entry['grants'] ?? null)) {
            continue;
        }

        foreach ($entry['grants'] as $grantIndex => $grant) {
            if (!is_array($grant) || ($grant['type'] ?? null) !== 'characteristic_modify') {
                continue;
            }

            $grant['source_code'] = 'perfection';
            $grants[$levelIndex]['grants'][$grantIndex] = $grant;
        }
    }

    $spec['grants'] = $grants;

    return $spec;
}

/**
 * Добавляет параметр задержки к состоянию отравления.
 *
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function withPoisonDelay85(array $spec): array
{
    $parameters = is_array($spec['parameters'] ?? null) ? $spec['parameters'] : [];
    foreach ($parameters as $parameter) {
        if (is_array($parameter) && ($parameter['code'] ?? null) === 'delay') {
            return $spec;
        }
    }

    $parameters[] = ['code' => 'delay', 'type' => 'int', 'default' => 0];
    $spec['parameters'] = $parameters;

    return $spec;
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
$stats = ['changed' => [], 'errors' => []];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $spec = $record->getSpecDocument();
    $changed = $spec;
    $description = $record->getDescription();

    if ($record->getType() === 'ability' && $code === 'poison-resistance') {
        $changed = withPoisonResistance85($changed);
        $description = 'Стойкость к ядам: +3X к Стойкости от совершенства против урона любой группы poison. '
            . 'Стоимость — 2 ОС за уровень X.';
    }

    if ($record->getType() === 'state' && $code === 'poisoning') {
        $changed = withPoisonDelay85($changed);
        $description = 'Отравление: периодический урон силой яда. Сила, тип урона, интервал, '
            . 'выведение и задержка до первого тика задаются при наложении.';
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
        $description,
        $changed,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    ));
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
        fwrite(STDERR, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    exit(3);
}

if (!$commit) {
    fwrite(STDOUT, "Dry-run: состав проходит проверку ревизии.\n");
    exit(0);
}

$catalog = currentCatalog85($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
