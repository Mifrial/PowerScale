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
    fwrite(STDOUT, "php tools/rule-migrate-100.php [--space=13] [--from=99] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 99);
$to = $from + 1;
$commit = isset($options['commit']);

const RUN_ABILITY_100 = 'run';
const RUN_START_STEP_100 = 'run-start';
const RUN_CONTINUE_STEP_100 = 'run-continue';
const SPRINT_ABILITY_100 = 'sprint';
const SPRINT_START_STEP_100 = 'sprint-start';
const SPRINT_CONTINUE_STEP_100 = 'sprint-continue';
const TURN_ABILITY_100 = 'turn';
const DODGE_ABILITY_100 = 'dodge';
const TURN_MAX_DEGREES_100 = 180;
const FREE_TURN_DEGREES_100 = 90;
const TURN_NAME_100 = 'Поворот';
const TURN_DESCRIPTION_100 = 'Действие-реакция: повернуться до 180°. Стоит 1 ОД — как обычное действие '
    . 'или вместе с ударом; снимает помехи фланговой атаки.';

/**
 * Дописывает бесплатный поворот в операции движения.
 *
 * @param array<int, mixed> $operations Операции шага.
 * @param int $maxDegrees Максимум бесплатного поворота.
 *
 * @return array<int, mixed> Операции.
 */
function withMovementFreeTurn100(array $operations, int $maxDegrees): array
{
    foreach ($operations as $index => $operation) {
        if (!is_array($operation) || ($operation['type'] ?? null) !== 'movement') {
            continue;
        }

        $operation['freeTurn'] = ['maxDegrees' => $maxDegrees, 'free' => true];
        $operations[$index] = $operation;
    }

    return $operations;
}

/**
 * Повторяет операции старта в шаге продолжения процесса.
 *
 * @param array<string, mixed> $spec Спека процесса.
 * @param string $startCode Код шага старта.
 * @param string $continueCode Код шага продолжения.
 * @param int $maxDegrees Максимум бесплатного поворота.
 *
 * @return array<string, mixed>|null Спека или null, если шаги не найдены.
 */
function withChainedStepOperations100(
    array $spec,
    string $startCode,
    string $continueCode,
    int $maxDegrees,
): ?array {
    $process = is_array($spec['process'] ?? null) ? $spec['process'] : [];
    $steps = is_array($process['steps'] ?? null) ? $process['steps'] : [];
    $startOperations = null;
    foreach ($steps as $step) {
        if (!is_array($step) || ($step['code'] ?? null) !== $startCode) {
            continue;
        }

        $operations = is_array($step['operations'] ?? null) ? $step['operations'] : [];
        $startOperations = withMovementFreeTurn100($operations, $maxDegrees);
    }

    if ($startOperations === null) {
        return null;
    }

    $startFound = false;
    $continueFound = false;
    foreach ($steps as $index => $step) {
        if (!is_array($step)) {
            continue;
        }

        $code = $step['code'] ?? null;
        if ($code === $startCode || $code === $continueCode) {
            $step['operations'] = $startOperations;
            $steps[$index] = $step;
            $startFound = $startFound || $code === $startCode;
            $continueFound = $continueFound || $code === $continueCode;
        }
    }

    if (!$startFound || !$continueFound) {
        return null;
    }

    $process['steps'] = $steps;
    $spec['process'] = $process;

    return $spec;
}

/**
 * Делает карточку поворота действием-реакцией.
 *
 * @param array<string, mixed> $spec Спека карточки.
 *
 * @return array<string, mixed> Спека.
 */
function withTurnOperation100(array $spec): array
{
    $spec['operations'] = [
        [
            'type' => 'turn',
            'maxDegrees' => TURN_MAX_DEGREES_100,
        ],
    ];

    $components = is_array($spec['action_components'] ?? null) ? $spec['action_components'] : [];
    foreach ($components as $index => $component) {
        if (!is_array($component) || ($component['resource_code'] ?? null) !== 'action-points') {
            continue;
        }

        $component['label'] = 'Действие-реакция';
        $components[$index] = $component;
    }

    $spec['action_components'] = $components;

    return $spec;
}

/**
 * Убирает из карточки операции поворота.
 *
 * @param array<string, mixed> $spec Спека карточки.
 *
 * @return array<string, mixed> Спека.
 */
function withoutTurnOperation100(array $spec): array
{
    $operations = is_array($spec['operations'] ?? null) ? $spec['operations'] : [];
    $kept = [];
    foreach ($operations as $operation) {
        if (is_array($operation) && ($operation['type'] ?? null) === 'turn') {
            continue;
        }

        $kept[] = $operation;
    }

    if ($kept === []) {
        unset($spec['operations']);

        return $spec;
    }

    $spec['operations'] = $kept;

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
function currentCatalog100(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Название и описание карточки после правки.
 *
 * @param string $code Код карточки.
 * @param string $name Прежнее название.
 * @param string $description Прежнее описание.
 *
 * @return array{0: string, 1: string} Новые название и описание.
 */
function cardText100(string $code, string $name, string $description): array
{
    if ($code === TURN_ABILITY_100) {
        return [TURN_NAME_100, TURN_DESCRIPTION_100];
    }

    return [$name, $description];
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
$stats = ['changed' => [], 'errors' => []];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    $spec = $record->getSpecDocument();
    $changed = $spec;
    if ($code === RUN_ABILITY_100) {
        $changed = withChainedStepOperations100(
            $spec,
            RUN_START_STEP_100,
            RUN_CONTINUE_STEP_100,
            FREE_TURN_DEGREES_100,
        );
    } elseif ($code === SPRINT_ABILITY_100) {
        $changed = withChainedStepOperations100(
            $spec,
            SPRINT_START_STEP_100,
            SPRINT_CONTINUE_STEP_100,
            FREE_TURN_DEGREES_100,
        );
    } elseif ($code === TURN_ABILITY_100) {
        $changed = withTurnOperation100($spec);
    } elseif ($code === DODGE_ABILITY_100) {
        $changed = withoutTurnOperation100($spec);
    }

    if ($changed === null) {
        $stats['errors'][] = $code . ': не найдены шаги процесса';
        $changed = $spec;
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

    [$name, $description] = cardText100($code, $record->getName(), $record->getDescription());
    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $record->getType(),
        $name,
        $description,
        $changed,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    ));
}

foreach ([RUN_ABILITY_100, SPRINT_ABILITY_100, TURN_ABILITY_100, DODGE_ABILITY_100] as $requiredCode) {
    if (!isset($codes[$requiredCode])) {
        $stats['errors'][] = $requiredCode . ': карточка не найдена';
    }
}

$catalog = currentCatalog100($locator, $spaceId, $stats['errors']);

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

if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
