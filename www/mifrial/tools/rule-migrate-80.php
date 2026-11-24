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
    fwrite(STDOUT, "php tools/rule-migrate-80.php [--space=13] [--from=79] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;

$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 79);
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
function currentCatalog80(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Тики состояния, которые заменяют прежний кодовый путь.
 *
 * @param string $code Код состояния.
 *
 * @return array<int, array<string, mixed>> Тики.
 */
function ticksOfState80(string $code): array
{
    $ticks = [
        'blood-loss' => [
            ['type' => 'state_raise', 'target_state_code' => 'exhaustion', 'every' => 10, 'offset' => 0],
            [
                'type' => 'state_check',
                'check_code' => 'check-injury',
                'target_state_code' => 'maim',
                'at_least' => 40,
                'step' => 10,
                'difficulty' => ['kind' => 'exponential', 'base' => 2],
                'write' => 'failure',
                'when' => 'increased',
            ],
        ],
        'core-magic-deviation' => [[
            'type' => 'state_value_step',
            'field' => 'value',
            'amount' => ['type' => 'fixed', 'value' => -1],
            'remove_at_zero' => true,
        ]],
        'wound' => [
            [
                'type' => 'parameter_check',
                'check_code' => 'check-blood-clotting',
                'parameter' => 'clotting',
                'on_success' => 'add_rating',
                'clamp_max' => 'value',
            ],
            [
                'type' => 'state_add',
                'target_state_code' => 'blood-loss',
                'amount' => woundBlood80(),
                'per_unit' => false,
            ],
        ],
        'poisoning' => [[
            'type' => 'damage_over_time',
            'damage' => ['kind' => 'parameter', 'parameter' => 'strength'],
        ]],
    ];

    return $ticks[$code] ?? [];
}

/**
 * Формула остатка крови раны.
 *
 * `tick = max(0, value - if(is_set(heldBy), max(min(value, bandage + clotting), 1),
 * min(value, bandage + clotting)))`.
 *
 * @return array<string, mixed> Узел.
 */
function woundBlood80(): array
{
    $closure = [
        'type' => 'min',
        'items' => [
            ['type' => 'state_field', 'field' => 'value'],
            [
                'type' => 'add',
                'items' => [
                    ['type' => 'state_field', 'field' => 'parameters.bandage'],
                    ['type' => 'state_field', 'field' => 'parameters.clotting'],
                ],
            ],
        ],
    ];
    $held = [
        'type' => 'if',
        'condition' => ['type' => 'is_set', 'field' => 'parameters.heldBy'],
        'then' => ['type' => 'max', 'items' => [['type' => 'fixed', 'value' => 1], $closure]],
        'else' => $closure,
    ];

    return [
        'type' => 'max',
        'items' => [
            ['type' => 'fixed', 'value' => 0],
            [
                'type' => 'subtract',
                'items' => [['type' => 'state_field', 'field' => 'value'], $held],
            ],
        ],
    ];
}

/**
 * Схема параметров раны.
 *
 * @return array<int, array<string, mixed>> Параметры.
 */
function woundParameters80(): array
{
    return [
        ['code' => 'bandage', 'type' => 'int', 'default' => 0, 'min' => 0],
        ['code' => 'clotting', 'type' => 'int', 'default' => 0, 'min' => 0],
        ['code' => 'internal', 'type' => 'bool', 'default' => false],
        ['code' => 'aided', 'type' => 'bool', 'default' => false],
        ['code' => 'heldBy', 'type' => 'holder', 'default' => null],
    ];
}

/**
 * Схема параметров яда.
 *
 * @return array<int, array<string, mixed>> Параметры.
 */
function poisonParameters80(): array
{
    return [
        ['code' => 'strength', 'type' => 'dimensional', 'default' => ['base' => 1, 'size' => 0]],
        ['code' => 'periodicity', 'type' => 'periodicity', 'default' => ['kind' => 'literal', 'value' => 1, 'step' => 'turn']],
        ['code' => 'decay', 'type' => 'decay', 'default' => ['kind' => 'fixed', 'value' => 0]],
        ['code' => 'damage_type_code', 'type' => 'damage_type', 'default' => 'poison-1'],
    ];
}

/**
 * Переписывает состояние под ревизию 80.
 *
 * @param string $code Код.
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function state80(string $code, array $spec): array
{
    foreach ([
        'blood_loss',
        'burning',
        'poisoning',
        'magic_deviation',
        'decline_weakness',
        'decline_disabled',
        'decline_unconscious',
    ] as $flag) {
        unset($spec[$flag]);
    }

    $effects = is_array($spec['effects'] ?? null) ? $spec['effects'] : [];
    $dots = [];
    foreach ($effects as $index => $effect) {
        if (is_array($effect) && ($effect['type'] ?? null) === 'damage_over_time') {
            $dots[] = $effect;
            unset($effects[$index]);
        }
    }

    if (array_key_exists('effects', $spec)) {
        $spec['effects'] = array_values($effects);
    }
    $ticks = [...ticksOfState80($code), ...$dots];
    if ($ticks !== []) {
        $spec['ticks'] = $ticks;
    }

    if ($code === 'wound') {
        $spec['parameters'] = woundParameters80();
    }

    if ($code === 'poisoning') {
        $spec['parameters'] = poisonParameters80();
    }

    if ($code === 'maim') {
        $spec['check_code'] = 'check-injury';
    }

    if ($code === 'attractiveness') {
        $spec['value_min'] = -3;
        $spec['value_max'] = 3;
    }

    return $spec;
}

/**
 * Переписывает проверку под ревизию 80.
 *
 * @param string $code Код.
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function check80(string $code, array $spec): array
{
    $pools = [
        'check-injury' => ['dice_count' => 4, 'size' => 0],
        'check-blood-clotting' => ['dice_count' => 1, 'size' => 0],
    ];
    if (isset($pools[$code])) {
        $spec['roll_pool'] = $pools[$code];
    }

    $roles = ['weakness' => 'weakness', 'disabled' => 'disabled', 'unconscious' => 'unconscious'];
    if (is_array($spec['outcomes'] ?? null)) {
        foreach ($spec['outcomes'] as $index => $outcome) {
            if (!is_array($outcome)) {
                continue;
            }

            $stateCode = $outcome['state_rule_code'] ?? null;
            if (is_string($stateCode) && isset($roles[$stateCode])) {
                $spec['outcomes'][$index]['role'] = $roles[$stateCode];
            }
        }
    }

    return $spec;
}

/**
 * Переводит старый грант `state_code/amount` в адресуемую форму.
 *
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function ability80(array $spec): array
{
    if (!is_array($spec['grants'] ?? null)) {
        return $spec;
    }

    foreach ($spec['grants'] as $level => $entry) {
        if (!is_array($entry) || !is_array($entry['grants'] ?? null)) {
            continue;
        }

        foreach ($entry['grants'] as $index => $grant) {
            if (!is_array($grant) || ($grant['type'] ?? null) !== 'state_modify') {
                continue;
            }

            if (!array_key_exists('state_code', $grant) && !array_key_exists('amount', $grant)) {
                continue;
            }

            $grant['target_state_code'] = $grant['state_code'] ?? null;
            $grant['target'] = 'value';
            $grant['operation'] = 'add';
            $grant['value'] = $grant['amount'] ?? null;
            unset($grant['state_code'], $grant['amount']);
            if (!array_key_exists('per_unit', $grant)) {
                $grant['per_unit'] = false;
            }

            $spec['grants'][$level]['grants'][$index] = $grant;
        }
    }

    return $spec;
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
$entries = [];
foreach ($slice->getItems() as $record) {
    $spec = $record->getSpecDocument();
    $changed = match ($record->getType()) {
        'state' => state80($record->getCode(), $spec),
        'check' => check80($record->getCode(), $spec),
        default => ability80($spec),
    };

    if ($changed === $spec) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        $stats['kept']++;
        continue;
    }

    if ($show !== null && $show === $record->getCode()) {
        fwrite(STDOUT, json_encode($changed, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $body = new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $changed,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    );
    $read = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $record->getCode() . ': spec ' . $read->getShapeKey();
    }

    $entries[] = RuleCommitEntry::put($record->getCode(), $body);
    $stats['put'][] = $record->getCode();
}

$catalog = currentCatalog80($locator, $spaceId, $stats['errors']);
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

$guard = new RuleRevisionSpecGuard($locator->get(IRuleContainer::class)->get(IRules::class));
try {
    $guard->assertEntries($spaceId, $entries, $from);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Состав не проходит проверку: ' . $exception->getMessage() . PHP_EOL);
    if (method_exists($exception, 'getErrorDetails')) {
        fwrite(STDERR, json_encode($exception->getErrorDetails(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    exit(3);
}

if (!$commit) {
    fwrite(STDOUT, "Dry-run: состав проходит проверку ревизии.\n");
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
