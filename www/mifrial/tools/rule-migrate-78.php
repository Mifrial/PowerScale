<?php

declare(strict_types=1);

use Mifrial\Core\SmartTable\Interface\Container\ISmartTableContainer;
use Mifrial\Core\SmartTable\Interface\Service\ISmartTableGateway;
use Mifrial\Roleplay\Keyword\Exception\KeywordNotFoundException;
use Mifrial\Roleplay\Keyword\Interface\Container\IKeywordContainer;
use Mifrial\Roleplay\Keyword\Interface\Service\IKeywords;
use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalog;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogPlacement;
use Mifrial\Roleplay\RuleSpace\Dto\RuleSpaceCatalogSection;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;
use Mifrial\Roleplay\RuleSpace\Repository\RuleSpaceCatalogRepository;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogItemTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceCatalogSectionTable;
use Mifrial\Roleplay\RuleSpace\Table\RuleSpaceRevisionCatalogTable;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-78.php [--space=13] [--from=77] [--commit]\n");
    exit(0);
}

$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 77);
$to = $from + 1;
$commit = isset($options['commit']);

/**
 * Собирает каталог с переименованными секциями и без размещений удалённых кодов.
 *
 * @param mixed $locator Локатор.
 * @param int $spaceId Мир.
 * @param array<string, true> $compositionCodes Коды состава ревизии.
 * @param array<string, mixed> $stats Статистика.
 *
 * @return RuleSpaceCatalog|null Каталог или null при ошибке.
 */
function buildCorrectedCatalog(mixed $locator, int $spaceId, array $compositionCodes, array &$stats): ?RuleSpaceCatalog
{
    $container = $locator->get(ISmartTableContainer::class);
    $gateway = $container->get(ISmartTableGateway::class);
    if (!$gateway instanceof ISmartTableGateway) {
        $stats['errors'][] = 'catalog: SmartTable gateway is unavailable';

        return null;
    }

    $repository = new RuleSpaceCatalogRepository(
        $gateway->open(RuleSpaceCatalogSectionTable::class)->records(),
        $gateway->open(RuleSpaceCatalogItemTable::class)->records(),
        $gateway->open(RuleSpaceRevisionCatalogTable::class)->records(),
    );
    $version = $repository->findLatestSectionVersion($spaceId);
    if ($version === null) {
        $stats['errors'][] = 'catalog: no latest section snapshot';

        return null;
    }

    $names = ['species-aedo' => 'Аэдо', 'species-feador' => 'Фэадор'];
    $latest = $repository->getBySectionVersion($spaceId, $version);
    $sections = [];
    foreach ($latest->getSections() as $section) {
        $code = $section->getCode();
        if (isset($names[$code])) {
            $stats['catalog_renamed_sections'][] = $code;
            $sections[] = new RuleSpaceCatalogSection(
                $code,
                $names[$code],
                $section->getParentCode(),
                $section->getSortOrder(),
                $section->getCatalogRootFor(),
            );
            continue;
        }

        $sections[] = new RuleSpaceCatalogSection(
            $code,
            $section->getName(),
            $section->getParentCode(),
            $section->getSortOrder(),
            $section->getCatalogRootFor(),
        );
    }

    $placements = [];
    foreach ($latest->getPlacements() as $placement) {
        if (!isset($compositionCodes[$placement->getRuleCode()])) {
            $stats['catalog_dropped'][] = $placement->getRuleCode();
            continue;
        }

        $placements[] = new RuleSpaceCatalogPlacement(
            $placement->getRuleCode(),
            $placement->getSectionCode(),
            $placement->getSortOrder(),
        );
    }

    try {
        return RuleSpaceCatalog::fromParts($sections, $placements);
    } catch (Throwable $exception) {
        $stats['errors'][] = 'catalog: ' . $exception->getMessage();

        return null;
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

$stats = [
    'kept' => [],
    'put' => [],
    'removed' => [],
    'catalog_renamed_sections' => [],
    'catalog_dropped' => [],
    'errors' => [],
];

$slice = $spaces->getRevision($spaceId, $from);
$records = [];
foreach ($slice->getItems() as $record) {
    $records[$record->getCode()] = $record;
}

$removedCodes = ['wood-elves', 'verto', 'arilet', 'liten', 'truul'];
foreach ($removedCodes as $code) {
    if (!isset($records[$code])) {
        $stats['errors'][] = $code . ': нет в базовой ревизии';
    }
}

foreach (['aedo', 'feador', 'teron'] as $code) {
    if (!isset($records[$code])) {
        $stats['errors'][] = $code . ': нет в базовой ревизии';
    }
}

try {
    $aedoKeywordId = $keywords->getByCode('aedo')->getId();
    $woodElfKeywordId = $keywords->getByCode('wood-elf')->getId();
} catch (KeywordNotFoundException $exception) {
    $stats['errors'][] = 'keyword: ' . $exception->getMessage();
    $aedoKeywordId = 0;
    $woodElfKeywordId = 0;
}

/**
 * Заменяет признак wood-elf на aedo и сохраняет остальные.
 *
 * @param array<int, int> $ids Исходные id.
 * @param int $aedoId Id aedo.
 * @param int $woodElfId Id wood-elf.
 *
 * @return array<int, int> Итоговые id.
 */
function elvenKeywordIds(array $ids, int $aedoId, int $woodElfId): array
{
    $result = [];
    foreach ($ids as $id) {
        if ($id === $woodElfId) {
            continue;
        }

        $result[] = $id;
    }

    if (!in_array($aedoId, $result, true)) {
        $result[] = $aedoId;
    }

    return $result;
}

$feadorSpec = $records['feador']->getSpecDocument();
$feadorSpec['abilities'] = array_values(array_filter(
    $feadorSpec['abilities'] ?? [],
    static fn (array $ability): bool => ($ability['ability_code'] ?? '') !== 'magic-core-capacity',
));

$teronSpec = $records['teron']->getSpecDocument();
$teronSpec['abilities'] = array_values(array_filter(
    $teronSpec['abilities'] ?? [],
    static fn (array $ability): bool => ($ability['ability_code'] ?? '') !== 'magic-resistance',
));

$bodies = [
    'aedo' => new RuleVersionBody(
        $records['aedo']->getType(),
        'Аэдо',
        $records['aedo']->getDescription(),
        $records['aedo']->getSpecDocument(),
        $records['aedo']->getKeywordIds(),
        $records['aedo']->getMechanics(),
        $records['aedo']->getContentStatus(),
        $records['aedo']->getContentNote(),
    ),
    'feador' => new RuleVersionBody(
        $records['feador']->getType(),
        'Фэадор',
        $records['feador']->getDescription(),
        $feadorSpec,
        elvenKeywordIds($records['feador']->getKeywordIds(), $aedoKeywordId, $woodElfKeywordId),
        $records['feador']->getMechanics(),
        $records['feador']->getContentStatus(),
        $records['feador']->getContentNote(),
    ),
    'teron' => new RuleVersionBody(
        $records['teron']->getType(),
        'Терон',
        'Эльфийский род Терон ведёт свою историю от великого древа Терондил, ' .
        'унаследовав от него стойкость и магические способности.',
        $teronSpec,
        elvenKeywordIds($records['teron']->getKeywordIds(), $aedoKeywordId, $woodElfKeywordId),
        $records['teron']->getMechanics(),
        $records['teron']->getContentStatus(),
        $records['teron']->getContentNote(),
    ),
];

foreach ($bodies as $code => $body) {
    $stats['put'][] = $code;
    $read = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': spec ' . $read->getShapeKey();
    }
}

$entries = [];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if (in_array($code, $removedCodes, true) || !$record->isActive()) {
        $stats['removed'][] = $code;
        continue;
    }

    if (isset($bodies[$code])) {
        $entries[] = RuleCommitEntry::put($code, $bodies[$code]);
        continue;
    }

    $entries[] = RuleCommitEntry::keep($record->getVersionId());
    $stats['kept'][] = $code;
}

$compositionCodes = [];
foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if (in_array($code, $removedCodes, true) || !$record->isActive()) {
        continue;
    }

    $compositionCodes[$code] = true;
}

foreach ($bodies as $code => $body) {
    $compositionCodes[$code] = true;
}

$catalog = buildCorrectedCatalog($locator, $spaceId, $compositionCodes, $stats);
if ($commit && !$catalog instanceof RuleSpaceCatalog) {
    $stats['errors'][] = 'catalog: не собран снимок для публикации';
}

$report = [
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
    'counts' => [
        'kept' => count($stats['kept']),
        'put' => count($stats['put']),
        'removed' => count($stats['removed']),
        'entries' => count($entries),
    ],
];
fwrite(STDOUT, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== []) {
    fwrite(STDERR, "Есть ошибки; публикация остановлена.\n");
    exit(2);
}

if (!$commit) {
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, $catalog, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
