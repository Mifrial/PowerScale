<?php

declare(strict_types=1);

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Service\RuleRevisionSpecGuard;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'show::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-107.php [--space=13] [--from=106] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 106);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Способность «Даргран Блют» как сопутствующее действие.
 *
 * @return array<string, array<string, mixed>> Код => карточка.
 */
function g4Rules107(): array
{
    return [
        'dragon-blood' => [
            'type' => 'ability',
            'name' => 'Даргран Блют',
            'description' => 'Воззвать к силе драконьей крови. Сопутствующее действие: прогресс копится за каждый '
                . 'потраченный ОД; по завершении выбирается X эффектов родословной на N ходов, затем откат T ходов.',
            'keywords' => [],
            'spec' => [
                'type' => 'action',
                'concomitant' => true,
                'zones' => [],
                'requirements' => [[
                    'level' => 1,
                    'requirements' => [['type' => 'state_absent', 'state_code' => 'lineage-cooldown']],
                ]
                ],
                'grants' => [],
                'parent_ability_code' => null,
                'parameters' => [
                    [
                        'code' => 'x',
                        'label' => 'X',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 1,
                        'min' => 1,
                        'max' => 2,
                    ],
                    [
                        'code' => 'n',
                        'label' => 'N',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 2,
                        'min' => 1,
                    ],
                    [
                        'code' => 't',
                        'label' => 'T',
                        'kind' => 'scalar',
                        'resolution' => 'purchase',
                        'default' => 6000,
                        'min' => 0,
                    ],
                ],
                'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 2]],
                'action_effects' => [
                    [
                        'type' => 'apply_state',
                        'state_code' => 'lineage',
                        'parameter_map' => ['duration' => 'n'],
                        'choices' => ['codes' => 'x'],
                    ],
                    [
                        'type' => 'apply_state',
                        'state_code' => 'lineage-cooldown',
                        'parameter_map' => ['duration' => 't'],
                    ],
                ],
            ],
            'note' => 'Сопутствующее действие: 2 ОД копятся прогрессом; откат lineage-cooldown.',
        ],
    ];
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
$stats = ['changed' => [], 'added' => [], 'renamed' => [], 'errors' => []];
$targets = g4Rules107();

foreach ($slice->getItems() as $record) {
    if (isset($targets[$record->getCode()])) {
        $codes[$record->getCode()] = true;
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

foreach ($targets as $code => $rule) {
    if (!isset($codes[$code])) {
        $stats['errors'][] = $code . ': карточка не найдена в ревизии';
        continue;
    }

    $read = RuleSpecs::read($rule['type'], $rule['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    $stats['changed'][] = $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($rule['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $rule['type'],
        $rule['name'],
        $rule['description'],
        $rule['spec'],
        $rule['keywords'],
        [],
        'needs_work',
        $rule['note'],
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
        fwrite(STDOUT, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    exit(3);
}

if (!$commit) {
    fwrite(STDOUT, "Dry-run: состав проходит проверку ревизии.\n");
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, null, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
