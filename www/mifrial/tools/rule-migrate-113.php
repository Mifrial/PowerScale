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
    fwrite(STDOUT, "php tools/rule-migrate-113.php [--space=13] [--from=112] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 112);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Вид с покупной ссылкой на огненное дыхание.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если ссылка уже покупная.
 */
function speciesBody113(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    $changed = false;
    foreach ($abilities as $index => $ability) {
        if (
            !is_array($ability)
            || ($ability['ability_code'] ?? null) !== 'fire-breath'
            || ($ability['automatic'] ?? null) === false
        ) {
            continue;
        }

        $abilities[$index]['automatic'] = false;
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
 * Карточка огненного дыхания с ценой 1 ОС.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если цена уже стоит.
 */
function fireBreathBody113(RuleVersionRecord $record): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $zones = is_array($spec['zones'] ?? null) ? $spec['zones'] : [];
    if (isset($zones['os'])) {
        return null;
    }

    $zones['os'] = ['kind' => 'array', 'levels_cost' => [1]];
    $spec['zones'] = $zones;
    $note = $record->getContentNote();
    if ($note === '') {
        $note = 'Расовое заклинание Грогхаар; покупается за 1 ОС, площадь без авто-геометрии.';
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $note,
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
function currentCatalog113(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
    if ($code !== 'groghaar' && $code !== 'fire-breath') {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $body = $code === 'groghaar' ? speciesBody113($record) : fireBreathBody113($record);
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

$catalog = currentCatalog113($locator, $spaceId, $stats['errors']);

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
