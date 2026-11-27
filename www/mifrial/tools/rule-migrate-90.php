<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Keyword\Exception\KeywordNotFoundException;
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
    fwrite(STDOUT, "php tools/rule-migrate-90.php [--space=13] [--from=89] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 89);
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
function currentCatalog90(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
 * Спека врождённого предмета «Кожа».
 *
 * @return array<string, mixed> Спека.
 */
function skinSpec90(): array
{
    return [
        'category' => 'equipment',
        'cost_gm' => null,
        'innate' => true,
        'weight' => null,
        'special_rule_codes' => [],
        'inventory_visible' => false,
        'armor' => [
            'defense_slots' => [],
            'resistance_slots' => [],
            'characteristic_limits' => [],
        ],
        'projectile' => false,
    ];
}

/**
 * Спека автоматической способности «Естественная кожа».
 *
 * @return array<string, mixed> Спека.
 */
function naturalSkinSpec90(): array
{
    return [
        'type' => 'trait',
        'zones' => [
            'os' => [
                'kind' => 'array',
                'levels_cost' => [0],
            ],
        ],
        'grants' => [[
            'level' => 1,
            'grants' => [[
                'type' => 'item',
                'item_code' => 'skin',
                'quantity' => 1,
            ]],
        ]],
        'requirements' => [],
        'parent_ability_code' => null,
    ];
}

/**
 * Добавляет автоматическую ссылку на «Естественную кожу» виду.
 *
 * @param array<string, mixed> $spec Спека вида.
 *
 * @return array<string, mixed> Спека.
 */
function withNaturalSkin90(array $spec): array
{
    $abilities = is_array($spec['abilities'] ?? null) ? $spec['abilities'] : [];
    foreach ($abilities as $ability) {
        if (is_array($ability) && ($ability['ability_code'] ?? null) === 'natural-skin') {
            return $spec;
        }
    }

    $abilities[] = [
        'ability_code' => 'natural-skin',
        'automatic' => true,
    ];
    $spec['abilities'] = $abilities;

    return $spec;
}

/**
 * Признак по коду или созданная запись.
 *
 * @param IKeywords $keywords Каталог.
 * @param string $code Код.
 * @param string $name Название.
 *
 * @return int Id.
 */
function keywordId90(IKeywords $keywords, string $code, string $name): int
{
    try {
        return $keywords->getByCode($code)->getId();
    } catch (KeywordNotFoundException) {
        return $keywords->add($code, $name);
    }
}

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$keywords = $locator->get(IKeywordContainer::class)->get(IKeywords::class);
if (!$keywords instanceof IKeywords) {
    fwrite(STDERR, "Не удалось получить сервис признаков\n");
    exit(1);
}

$traitKeyword = keywordId90($keywords, 'trait', 'Черта');
$racialKeyword = keywordId90($keywords, 'racial', 'Расовая');
$innateKeyword = keywordId90($keywords, 'innate', 'Врождённая');
$armorItemKeyword = keywordId90($keywords, 'armor-item', 'Доспех');
$naturalSectionKeyword = keywordId90($keywords, 'item-section-natural', 'Естественное');

$roots = ['human', 'elves', 'dwarves', 'orcs', 'ptitselyud'];

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$codes = [];
$stats = ['changed' => [], 'added' => [], 'errors' => []];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    $codes[$code] = true;
    $spec = $record->getSpecDocument();
    $changed = $spec;

    if ($record->getType() === 'species' && in_array($code, $roots, true)) {
        $changed = withNaturalSkin90($changed);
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

if (!isset($codes['skin'])) {
    $spec = skinSpec90();
    $read = RuleSpecs::read('item', $spec);
    if ($read->isBroken()) {
        $stats['errors'][] = 'skin: ' . $read->getShapeKey();
    }

    $stats['added'][] = 'skin';
    if ($show === 'skin') {
        fwrite(STDOUT, json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put('skin', new RuleVersionBody(
        'item',
        'Кожа',
        'Врождённая кожа: якорь для природных модификаторов. Сама по себе не даёт защиты, '
        . 'сопротивлений или маны.',
        $spec,
        [$armorItemKeyword, $naturalSectionKeyword],
        [],
        'needs_work',
        'Строка скрыта в инвентаре (inventory_visible: false); модификаторы кожи выдаются карточками.',
    ));
}

if (!isset($codes['natural-skin'])) {
    $spec = naturalSkinSpec90();
    $read = RuleSpecs::read('ability', $spec);
    if ($read->isBroken()) {
        $stats['errors'][] = 'natural-skin: ' . $read->getShapeKey();
    }

    $stats['added'][] = 'natural-skin';
    if ($show === 'natural-skin') {
        fwrite(STDOUT, json_encode($spec, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $entries[] = RuleCommitEntry::put('natural-skin', new RuleVersionBody(
        'ability',
        'Естественная кожа',
        'Врождённая кожа как якорь природных модификаторов. Автоматически есть у всех корневых видов.',
        $spec,
        [$traitKeyword, $racialKeyword, $innateKeyword],
        [],
        'needs_work',
        'Автоматическая расовая способность; сама по себе не даёт защиты.',
    ));
}

$catalog = currentCatalog90($locator, $spaceId, $stats['errors']);
if ($catalog instanceof RuleSpaceCatalog) {
    $placed = [];
    foreach ($catalog->getPlacements() as $placement) {
        $placed[$placement->getRuleCode()] = true;
    }

    $additions = [];
    if (!isset($placed['skin'])) {
        $additions[] = new RuleSpaceCatalogPlacement('skin', 'items-equipment-armor', 900);
    }

    if (!isset($placed['natural-skin'])) {
        $additions[] = new RuleSpaceCatalogPlacement('natural-skin', 'abilities-innate-individual', 902);
    }

    if ($additions !== []) {
        $catalog = RuleSpaceCatalog::fromParts(
            array_values($catalog->getSections()),
            [...$catalog->getPlacements(), ...$additions],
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

$catalog ??= currentCatalog90($locator, $spaceId, $stats['errors']);
if (!$catalog instanceof RuleSpaceCatalog) {
    fwrite(STDERR, "Каталог не собран; публикация остановлена.\n");
    exit(2);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
