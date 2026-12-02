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
    fwrite(STDOUT, "php tools/rule-migrate-106.php [--space=13] [--from=105] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 105);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Карточки-процессы с одним повторяемым шагом.
 *
 * @return array<string, array{start: string, description: string}> Код => шаг-основание и описание.
 */
function singleStepTargets106(): array
{
    return [
        'run' => ['start' => 'run-start', 'description' => 'Часть бега.'],
        'sprint' => ['start' => 'sprint-start', 'description' => 'Часть спринта.'],
    ];
}

/**
 * Шаг процесса на основе шага-основания.
 *
 * @param array<string, mixed> $step Шаг-основание.
 * @param string $code Код шага.
 * @param string $name Название шага.
 * @param string $description Описание шага.
 *
 * @return array<string, mixed> Шаг.
 */
function singleStep106(array $step, string $code, string $name, string $description): array
{
    $step['code'] = $code;
    $step['name'] = $name;
    $step['description'] = $description;

    return $step;
}

/**
 * Тело карточки процесса с одним повторяемым шагом.
 *
 * @param RuleVersionRecord $record Запись карточки.
 * @param string $startCode Код шага-основания.
 * @param string $stepDescription Описание нового шага.
 *
 * @return RuleVersionBody|null Тело или null, если шага-основания нет.
 */
function singleStepBody106(RuleVersionRecord $record, string $startCode, string $stepDescription): ?RuleVersionBody
{
    $spec = $record->getSpecDocument();
    $process = is_array($spec['process'] ?? null) ? $spec['process'] : [];
    $steps = is_array($process['steps'] ?? null) ? $process['steps'] : [];

    $base = null;
    foreach ($steps as $step) {
        if (is_array($step) && ($step['code'] ?? null) === $startCode) {
            $base = $step;
            break;
        }
    }

    if ($base === null) {
        return null;
    }

    $code = $record->getCode();
    $process['steps'] = [singleStep106($base, $code, $record->getName(), $stepDescription)];
    $process['start_step_code'] = $code;
    $process['transition'] = [
        'mode' => 'custom',
        'edges' => [['from' => $code, 'to' => $code]],
    ];
    unset($process['exit_step_codes']);
    $spec['process'] = $process;

    $note = $record->getContentNote();
    if (!str_contains($note, 'один повторяемый шаг')) {
        $note = trim($note . ' Шаги объединены в один повторяемый шаг.');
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
function currentCatalog106(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
$targets = singleStepTargets106();
$entries = [];
$seen = [];
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if (!isset($targets[$code])) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $seen[$code] = true;
    $body = singleStepBody106($record, $targets[$code]['start'], $targets[$code]['description']);
    if (!$body instanceof RuleVersionBody) {
        $stats['errors'][] = $code . ': шаг ' . $targets[$code]['start'] . ' не найден в ревизии';
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $read = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $stats['changed'][] = $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put($code, $body);
}

foreach (array_keys($targets) as $code) {
    if (!isset($seen[$code])) {
        $stats['errors'][] = $code . ': карточка не найдена в ревизии';
    }
}

$catalog = currentCatalog106($locator, $spaceId, $stats['errors']);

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
