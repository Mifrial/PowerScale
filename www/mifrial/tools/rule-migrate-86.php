<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Keyword\Interface\Service\IKeywords;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Interface\Container\IRuleContainer;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogPlacement;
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
    fwrite(STDOUT, "php tools/rule-migrate-86.php [--space=13] [--from=85] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 85);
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
function currentCatalog86(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Состояние Транса.
 *
 * @return array<string, mixed> Спека.
 */
function tranceState86(): array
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
function elvenTrance86(): array
{
    return [
        'type' => 'process',
        'zones' => [],
        'requirements' => [],
        'grants' => [],
        'parent_ability_code' => null,
        'process' => [
            'start_step_code' => 'partial',
            'exit_step_codes' => ['none'],
            'close_state_codes' => ['trance'],
            'transition' => ['mode' => 'chain', 'max_shift' => 1, 'direction' => 'both'],
            'steps' => [
                [
                    'code' => 'none',
                    'name' => 'Без транса',
                    'description' => 'Пробуждение.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => 1]],
                    'interruption' => ['mode' => 'emergency'],
                    'execution' => ['type' => 'action', 'action_code' => 'trance-wake'],
                ],
                [
                    'code' => 'partial',
                    'name' => 'Частичное отрешение',
                    'description' => 'Стадия 1.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => 1]],
                    'interruption' => ['mode' => 'emergency'],
                    'execution' => ['type' => 'action', 'action_code' => 'trance-partial'],
                ],
                [
                    'code' => 'deep',
                    'name' => 'Глубокое отрешение',
                    'description' => 'Стадия 2.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => 1]],
                    'interruption' => ['mode' => 'emergency'],
                    'execution' => ['type' => 'action', 'action_code' => 'trance-deep'],
                ],
                [
                    'code' => 'full',
                    'name' => 'Полное отрешение',
                    'description' => 'Стадия 3.',
                    'costs' => [['resource_code' => 'action-points', 'amount' => 1]],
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
function tranceStep86(int $amount): array
{
    return [
        'type' => 'action',
        'zones' => [],
        'requirements' => [],
        'grants' => [],
        'parent_ability_code' => null,
        'action_components' => [['type' => 'resource', 'resource_code' => 'action-points', 'amount' => 1]],
        'action_effects' => [['type' => 'apply_state', 'state_code' => 'trance', 'amount' => $amount]],
    ];
}

/**
 * Дочерняя проверка воли.
 *
 * @return array<string, mixed> Спека.
 */
function willChildCheck86(): array
{
    return [
        'type' => 'check',
        'parent_check_code' => 'check-willpower',
        'characteristic_code' => 'willpower',
        'willpower' => true,
        'allowed_modes' => 'both',
        'dialog_launch' => true,
        'difficulty_input' => ['kind' => 'ask'],
    ];
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$keywordsService = $locator->get(IKeywordContainer::class)->get(IKeywords::class);
if (!$keywordsService instanceof IKeywords) {
    fwrite(STDERR, "Не удалось получить справочник признаков\n");
    exit(1);
}

$keywordNames = [
    'pain' => ['Боль', 'Проверка связана с болью'],
    'emotion' => ['Эмоции', 'Проверка связана с эмоциями'],
    'desire' => ['Желание', 'Проверка связана с желанием'],
    'fear' => ['Ужас', 'Проверка связана со страхом'],
];
$keywordIds = [];
foreach ($keywordsService->getList() as $keyword) {
    $keywordIds[$keyword->getCode()] = $keyword->getId();
}

$pendingKeywords = [];
foreach (array_keys($keywordNames) as $code) {
    if (!isset($keywordIds[$code])) {
        $pendingKeywords[] = $code;
    }
}

if ($commit) {
    foreach ($pendingKeywords as $code) {
        [$name, $description] = $keywordNames[$code];
        $keywordIds[$code] = $keywordsService->add($code, $name, $description);
    }
}

$stats = [
    'changed' => [],
    'added' => [],
    'keywords_pending' => $pendingKeywords,
    'keywords_created' => $commit ? $pendingKeywords : [],
    'errors' => [],
];

$slice = $spaces->getRevision($spaceId, $from);
$present = [];
foreach ($slice->getItems() as $record) {
    $present[$record->getCode()] = $record;
}

$checkKeywordIds = static function (array $codes) use ($keywordIds): array {
    $ids = [];
    foreach ($codes as $code) {
        if (isset($keywordIds[$code])) {
            $ids[] = $keywordIds[$code];
        }
    }

    return $ids;
};

$processKeywordIds = isset($keywordIds['process']) ? [$keywordIds['process']] : [];
$actionKeywordIds = isset($keywordIds['action']) ? [$keywordIds['action']] : [];

$cards = [
    'trance' => [
        'type' => 'state',
        'name' => 'Транс',
        'description' => 'Стадия эльфийского транса: 0 — нет, 3 — полное отрешение.',
        'spec' => tranceState86(),
        'keywordIds' => [],
    ],
    'elven-trance' => [
        'type' => 'ability',
        'name' => 'Эльфийский транс',
        'description' => 'Погружение в транс шагами и пробуждение.',
        'spec' => elvenTrance86(),
        'keywordIds' => $processKeywordIds,
    ],
    'trance-wake' => [
        'type' => 'ability',
        'name' => 'Пробуждение',
        'description' => 'Служебная карточка шага: снимает транс.',
        'spec' => tranceStep86(0),
        'keywordIds' => $actionKeywordIds,
    ],
    'trance-partial' => [
        'type' => 'ability',
        'name' => 'Частичное отрешение',
        'description' => 'Служебная карточка шага: ставит стадию 1.',
        'spec' => tranceStep86(1),
        'keywordIds' => $actionKeywordIds,
    ],
    'trance-deep' => [
        'type' => 'ability',
        'name' => 'Глубокое отрешение',
        'description' => 'Служебная карточка шага: ставит стадию 2.',
        'spec' => tranceStep86(2),
        'keywordIds' => $actionKeywordIds,
    ],
    'trance-full' => [
        'type' => 'ability',
        'name' => 'Полное отрешение',
        'description' => 'Служебная карточка шага: ставит стадию 3.',
        'spec' => tranceStep86(3),
        'keywordIds' => $actionKeywordIds,
    ],
    'check-fear' => [
        'type' => 'check',
        'name' => 'Проверка страха',
        'description' => 'Воля против страха и эмоций.',
        'spec' => willChildCheck86(),
        'keywordIds' => $checkKeywordIds(['willpower', 'emotion', 'fear']),
    ],
    'check-pain' => [
        'type' => 'check',
        'name' => 'Проверка боли',
        'description' => 'Воля против боли.',
        'spec' => willChildCheck86(),
        'keywordIds' => $checkKeywordIds(['willpower', 'pain']),
    ],
    'check-desire' => [
        'type' => 'check',
        'name' => 'Проверка желания',
        'description' => 'Воля против желания.',
        'spec' => willChildCheck86(),
        'keywordIds' => $checkKeywordIds(['willpower', 'desire']),
    ],
];

$entries = [];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $spec = $record->getSpecDocument();
    if ($code === 'feador') {
        $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
        $hasTrance = false;
        foreach ($abilities as $ability) {
            if (is_array($ability) && ($ability['ability_code'] ?? null) === 'elven-trance') {
                $hasTrance = true;
            }
        }

        if (!$hasTrance) {
            $abilities[] = ['automatic' => true, 'ability_code' => 'elven-trance'];
            $spec['abilities'] = $abilities;
            $stats['changed'][] = 'feador';
            if ($show === 'feador') {
                fwrite(STDOUT, json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
            }

            $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
                $record->getType(),
                $record->getName(),
                $record->getDescription(),
                $spec,
                $record->getKeywordIds(),
                $record->getMechanics(),
                $record->getContentStatus(),
                $record->getContentNote(),
            ));

            continue;
        }

        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    if (isset($cards[$code])) {
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

foreach ($cards as $code => $card) {
    $read = RuleSpecs::read($card['type'], $card['spec']);
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
        continue;
    }

    $stats['added'][] = isset($present[$code]) ? $code . ' (replace)' : $code;
    if ($show === $code) {
        fwrite(STDOUT, json_encode($card['spec'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put($code, new RuleVersionBody(
        $card['type'],
        $card['name'],
        $card['description'],
        $card['spec'],
        $card['keywordIds'],
        [],
        'needs_work',
    ));
}

$catalog = currentCatalog86($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $sections = [];
    foreach ($catalog->getSections() as $section) {
        $sections[$section->getCode()] = true;
    }

    foreach (['scenes-states', 'abilities-innate-individual'] as $sectionCode) {
        if (!isset($sections[$sectionCode])) {
            $stats['errors'][] = 'catalog: section ' . $sectionCode . ' is missing';
        }
    }

    $placements = [];
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placements[] = $placement;
        $placed[$placement->getRuleCode()] = true;
    }

    $desired = [
        'trance' => ['scenes-states', 900],
        'elven-trance' => ['abilities-innate-individual', 910],
    ];
    foreach ($desired as $code => [$sectionCode, $sort]) {
        if (isset($placed[$code])) {
            continue;
        }

        $placements[] = new RuleSpaceCatalogPlacement($code, $sectionCode, $sort);
    }

    try {
        $catalog = RuleSpaceCatalog::fromParts(array_values($catalog->getSections()), $placements);
    } catch (Throwable $exception) {
        $stats['errors'][] = 'catalog: ' . $exception->getMessage();
    }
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

$catalog ??= currentCatalog86($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
