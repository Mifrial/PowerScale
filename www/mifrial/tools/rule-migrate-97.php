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
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogSection;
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
    fwrite(STDOUT, "php tools/rule-migrate-97.php [--space=13] [--from=96] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 96);
$to = $from + 1;
$commit = isset($options['commit']);

const BODY_PLAN_CODE_97 = 'humanoid';
const BODY_PLAN_SECTION_97 = 'races-body-plans';
/** @var array<int, string> */
const LEGACY_BODY_ABILITIES_97 = ['natural-skin', 'humanoid-body'];

/**
 * Последний снимок каталога.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog|null Каталог или null.
 */
function currentCatalog97(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Убирает ссылки на прежние авто-черты из вида или расы.
 *
 * @param array<string, mixed> $spec Спека.
 *
 * @return array<string, mixed> Спека.
 */
function withoutLegacyBodyAbilities97(array $spec): array
{
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    $kept = [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && in_array($ability['ability_code'] ?? null, LEGACY_BODY_ABILITIES_97, true)) {
            continue;
        }

        $kept[] = $ability;
    }

    $spec['abilities'] = $kept;

    return $spec;
}

/**
 * Каталог без удалённых карточек и с секцией шаблонов тела.
 *
 * @param RuleSpaceCatalog $catalog Снимок.
 * @param array<int, string> $removed Удалённые коды.
 * @param array<int, string> $errors Ошибки.
 *
 * @return RuleSpaceCatalog Каталог.
 */
function bodyPlanCatalog97(RuleSpaceCatalog $catalog, array $removed, array &$errors): RuleSpaceCatalog
{
    $sections = $catalog->getSections();
    $hasSection = false;
    foreach ($sections as $section) {
        if ($section->getCode() === BODY_PLAN_SECTION_97) {
            $hasSection = true;
        }
    }

    if (!$hasSection) {
        $sections[] = new RuleSpaceCatalogSection(BODY_PLAN_SECTION_97, 'Шаблоны тела', 'races', 25, null);
    }

    $placements = [];
    foreach ($catalog->getPlacements() as $placement) {
        if (in_array($placement->getRuleCode(), $removed, true)) {
            continue;
        }

        $placements[] = $placement;
    }

    $placements[] = new RuleSpaceCatalogPlacement(BODY_PLAN_CODE_97, BODY_PLAN_SECTION_97, 10);

    try {
        return RuleSpaceCatalog::fromParts($sections, $placements);
    } catch (Throwable $exception) {
        $errors[] = 'catalog: ' . $exception->getMessage();

        return $catalog;
    }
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
$stats = ['changed' => [], 'removed' => [], 'added' => [], 'errors' => []];
$humanoidSpec = [
    'items' => [
        ['item_code' => 'skin', 'quantity' => 1],
        ['item_code' => 'ruka', 'quantity' => 2],
        ['item_code' => 'noga', 'quantity' => 2],
    ],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    if (in_array($code, LEGACY_BODY_ABILITIES_97, true)) {
        $stats['removed'][] = $code;
        continue;
    }

    $spec = $record->getSpecDocument();
    $changed = in_array($record->getType(), ['race', 'species'], true)
        ? withoutLegacyBodyAbilities97($spec)
        : $spec;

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

if (!isset($codes[BODY_PLAN_CODE_97])) {
    $read = RuleSpecs::read('body_plan', $humanoidSpec);
    if ($read->isBroken()) {
        $stats['errors'][] = BODY_PLAN_CODE_97 . ': ' . $read->getShapeKey();
    }

    if ($show === BODY_PLAN_CODE_97) {
        fwrite(STDOUT, json_encode($humanoidSpec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['added'][] = BODY_PLAN_CODE_97;
    $entries[] = RuleCommitEntry::put(BODY_PLAN_CODE_97, new RuleVersionBody(
        'body_plan',
        'Гуманоид',
        'Базовая кожа, две руки и две ноги. Виды и расы переопределяют только отклонения.',
        $humanoidSpec,
        [],
        [],
        'active',
        '',
    ));
}

foreach (['skin', 'ruka', 'noga'] as $itemCode) {
    if (!isset($codes[$itemCode])) {
        $stats['errors'][] = $itemCode . ': предмет не найден';
    }
}

$catalog = currentCatalog97($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $catalog = bodyPlanCatalog97($catalog, LEGACY_BODY_ABILITIES_97, $stats['errors']);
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

$catalog ??= currentCatalog97($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
