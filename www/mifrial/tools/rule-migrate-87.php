<?php

declare(strict_types=1);

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Service\RuleRevisionSpecGuard;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'show::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-87.php [--space=13] [--from=86] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 86);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Описание состояния транса.
 *
 * @return string Текст.
 */
function tranceDescription87(): string
{
    return 'Эльфийский транс (Тиэдор): 1 — частичное, 2 — глубокое, 3 — полное отрешение. '
        . 'Без транса строки состояния нет. '
        . 'Каждая стадия даёт −3 к Силе, Восприятию и Интеллекту; +3 к Воле на проверки против боли, эмоций и желаний; '
        . '+1 к свёртыванию ран; удваивает период отравлений и делит прирост кровопотери на 2.';
}

/**
 * Состояние Транса.
 *
 * @return array<string, mixed> Спека.
 */
function tranceState87(): array
{
    return [
        'value_type' => 'number',
        'aggregation' => 'set',
        'icon_code' => 'mdi-leaf',
        'value_min' => 0,
        'value_max' => 3,
        'effects' => [
            ['type' => 'characteristic_modify', 'characteristic_code' => 'strength', 'amount' => -3, 'per_unit' => true],
            ['type' => 'characteristic_modify', 'characteristic_code' => 'perception', 'amount' => -3, 'per_unit' => true],
            ['type' => 'characteristic_modify', 'characteristic_code' => 'intellect', 'amount' => -3, 'per_unit' => true],
            [
                'type' => 'characteristic_modify',
                'characteristic_code' => 'willpower',
                'amount' => 3,
                'per_unit' => true,
                'check_keywords' => ['pain', 'emotion', 'desire'],
            ],
            [
                'type' => 'check_advantage',
                'amount' => 1,
                'per_unit' => true,
                'check_codes' => ['check-blood-clotting'],
            ],
            [
                'type' => 'state_modify',
                'target_state_code' => 'poisoning',
                'target' => 'period',
                'operation' => 'multiply',
                'value' => ['type' => 'fixed', 'value' => 2],
                'per_unit' => true,
            ],
            [
                'type' => 'state_modify',
                'target_state_code' => 'blood-loss',
                'target' => 'damage',
                'operation' => 'divide',
                'value' => ['type' => 'fixed', 'value' => 2],
                'per_unit' => true,
            ],
        ],
    ];
}

/**
 * Тело процесса Транса.
 *
 * @return array<string, mixed> Спека.
 */
function elvenTrance87(): array
{
    return [
        'type' => 'process',
        'zones' => [],
        'requirements' => [],
        'grants' => [],
        'parent_ability_code' => null,
        'process' => [
            'start_step_code' => 'partial',
            'close_state_codes' => ['trance'],
            'transition' => ['mode' => 'chain', 'max_shift' => 1, 'direction' => 'both'],
            'steps' => [
                [
                    'code' => 'partial',
                    'name' => 'Частичное отрешение',
                    'description' => 'Стадия 1: −3 к Силе, Восприятию и Интеллекту; +3 к Воле против боли, '
                        . 'эмоций и желаний; +1 к свёртыванию ран; период ядов ×2, кровопотеря ÷2. '
                        . 'Из этой стадии можно выйти из транса.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => ['type' => 'turn', 'count' => 1]]],
                    'interruption' => ['mode' => 'normal'],
                    'execution' => ['type' => 'action', 'action_code' => 'trance-partial'],
                ],
                [
                    'code' => 'deep',
                    'name' => 'Глубокое отрешение',
                    'description' => 'Стадия 2: −6 к Силе, Восприятию и Интеллекту; +6 к Воле против боли, '
                        . 'эмоций и желаний; +2 к свёртыванию ран; период ядов ×4, кровопотеря ÷4.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => ['type' => 'turn', 'count' => 1]]],
                    'interruption' => ['mode' => 'emergency'],
                    'execution' => ['type' => 'action', 'action_code' => 'trance-deep'],
                ],
                [
                    'code' => 'full',
                    'name' => 'Полное отрешение',
                    'description' => 'Стадия 3: −9 к Силе, Восприятию и Интеллекту; +9 к Воле против боли, '
                        . 'эмоций и желаний; +3 к свёртыванию ран; период ядов ×6, кровопотеря ÷6. '
                        . 'Транс заменяет сон.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => ['type' => 'turn', 'count' => 1]]],
                    'interruption' => ['mode' => 'emergency'],
                    'execution' => ['type' => 'action', 'action_code' => 'trance-full'],
                ],
            ],
        ],
    ];
}

/**
 * Служебная карточка шага.
 *
 * @param int $amount Стадия.
 *
 * @return array<string, mixed> Спека.
 */
function tranceStep87(int $amount): array
{
    return [
        'type' => 'action',
        'zones' => [],
        'requirements' => [],
        'grants' => [],
        'parent_ability_code' => null,
        'action_components' => [
            ['type' => 'resource', 'resource_code' => 'action-points', 'amount' => ['type' => 'turn', 'count' => 1]],
        ],
        'action_effects' => [['type' => 'apply_state', 'state_code' => 'trance', 'amount' => $amount]],
    ];
}

/**
 * Описание процесса Транса.
 *
 * @return string Текст.
 */
function elvenTranceDescription87(): string
{
    return '<p><strong>Тиэдор</strong> — эльфийское погружение в себя. Транс идёт по стадиям; '
        . 'каждый шаг занимает один ход и стоит весь лимит ОД хода.</p>'
        . '<p>На каждой стадии: −1 размер к Силе, Восприятию и Интеллекту; +1 размер к Воле на проверки '
        . 'против боли, эмоций и желаний; +1 к проверке свёртывания ран; период отравлений ×2 за стадию; '
        . 'прирост кровопотери ÷2 за стадию.</p>'
        . '<p>Старт — «Частичное отрешение». Соседние стадии доступны в обе стороны, шаг можно повторять. '
        . 'Из «Частичного отрешения» можно выйти из транса без отдельного шага; на «Полном отрешении» '
        . 'транс заменяет сон.</p>';
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$stats = [
    'changed' => [],
    'errors' => [],
];

$slice = $spaces->getRevision($spaceId, $from);

$desired = [
    'trance' => [
        'type' => 'state',
        'name' => 'Транс',
        'description' => tranceDescription87(),
        'spec' => tranceState87(),
    ],
    'elven-trance' => [
        'type' => 'ability',
        'name' => 'Эльфийский транс',
        'description' => elvenTranceDescription87(),
        'spec' => elvenTrance87(),
    ],
    'trance-partial' => [
        'type' => 'ability',
        'name' => 'Частичное отрешение',
        'description' => 'Служебная карточка шага: ставит стадию 1.',
        'spec' => tranceStep87(1),
    ],
    'trance-deep' => [
        'type' => 'ability',
        'name' => 'Глубокое отрешение',
        'description' => 'Служебная карточка шага: ставит стадию 2.',
        'spec' => tranceStep87(2),
    ],
    'trance-full' => [
        'type' => 'ability',
        'name' => 'Полное отрешение',
        'description' => 'Служебная карточка шага: ставит стадию 3.',
        'spec' => tranceStep87(3),
    ],
];

$entries = [];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if ($code === 'trance-wake') {
        $stats['changed'][] = 'trance-wake (off)';
        $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
            $record->getType(),
            $record->getName(),
            $record->getDescription(),
            $record->getSpecDocument(),
            $record->getKeywordIds(),
            $record->getMechanics(),
            $record->getContentStatus(),
            $record->getContentNote(),
        ), false);

        continue;
    }

    $card = $desired[$code] ?? null;
    if ($card === null) {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());

        continue;
    }

    $read = RuleSpecs::read($card['type'], $card['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();

        continue;
    }

    $stats['changed'][] = $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($card['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $card['type'],
        $card['name'],
        $card['description'],
        $card['spec'],
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    ));
}

$catalog = $spaces->getCatalog($spaceId, $from);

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

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
