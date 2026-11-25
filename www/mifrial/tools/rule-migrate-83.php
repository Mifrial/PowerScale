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
    fwrite(STDOUT, "php tools/rule-migrate-83.php [--space=13] [--from=82] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 82);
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
function currentCatalog83(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Спека «Стойкости к яду».
 *
 * @return array<string, mixed> Спека.
 */
function poisonResistanceSpec83(): array
{
    return [
        'type' => 'trait',
        'zones' => ['os' => ['kind' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1]],
        'requirements' => [],
        'parent_ability_code' => null,
        'parameters' => [
            [
                'code' => 'x',
                'label' => 'X',
                'kind' => 'scalar',
                'resolution' => 'purchase',
                'default' => 1,
                'min' => 1,
                'max' => 10,
            ],
        ],
        'grants' => [
            [
                'level' => 1,
                'grants' => [
                    [
                        'type' => 'characteristic_modify',
                        'characteristic_code' => 'endurance',
                        'amount' => ['type' => 'parameter', 'parameter_code' => 'x', 'per_unit' => 1],
                        'source_code' => 'innate',
                        'damage_type_groups' => ['poison'],
                        'permanent' => true,
                    ],
                ],
            ],
        ],
    ];
}

/**
 * Добавляет группу poison к типу урона.
 *
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function withPoisonGroup83(array $spec): array
{
    $groups = is_array($spec['groups'] ?? null) ? $spec['groups'] : [];
    if (!in_array('poison', $groups, true)) {
        $groups[] = 'poison';
    }

    $spec['groups'] = array_values($groups);

    return $spec;
}

/**
 * Добавляет ссылку на карточку в виды Фэадора.
 *
 * @param array<string, mixed> $spec Спека вида.
 *
 * @return array<string, mixed> Спека.
 */
function withPoisonResistance83(array $spec): array
{
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && ($ability['ability_code'] ?? null) === 'poison-resistance') {
            return $spec;
        }
    }

    $abilities[] = [
        'ability_code' => 'poison-resistance',
        'automatic' => false,
        'parameters' => ['x' => ['base' => 1, 'size' => 0]],
    ];
    $spec['abilities'] = $abilities;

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
$codes = [];
$stats = ['changed' => [], 'added' => [], 'errors' => []];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    $spec = $record->getSpecDocument();
    $changed = $spec;

    if (
        $record->getType() === 'damage_type'
        && in_array($code, ['poison-1', 'poison-2', 'poison-3', 'spirit-1'], true)
    ) {
        $changed = withPoisonGroup83($changed);
    }

    if ($record->getType() === 'species' && $code === 'feador') {
        $changed = withPoisonResistance83($changed);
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
        $record->getDescription(),
        $changed,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $record->getContentNote(),
    ));
}

if (!isset($codes['poison-resistance'])) {
    $spec = poisonResistanceSpec83();
    $read = RuleSpecs::read('ability', $spec);
    if ($read->isBroken()) {
        $stats['errors'][] = 'poison-resistance: ' . $read->getShapeKey();
    }

    $stats['added'][] = 'poison-resistance';
    if ($show === 'poison-resistance') {
        fwrite(STDOUT, json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put('poison-resistance', new RuleVersionBody(
        'ability',
        'Стойкость к яду',
        'Стойкость к ядам: +X к Стойкости против урона любой группы poison.',
        $spec,
        [11, 31],
        [],
        'needs_work',
    ));
}

$catalog = currentCatalog83($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placed[$placement->getRuleCode()] = true;
    }

    if (!isset($placed['poison-resistance'])) {
        $catalog = RuleSpaceCatalog::fromParts(
            array_values($catalog->getSections()),
            [
                ...$catalog->getPlacements(),
                new RuleSpaceCatalogPlacement('poison-resistance', 'abilities-innate-individual', 900),
            ],
        );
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

if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
