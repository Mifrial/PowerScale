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
    fwrite(STDOUT, "php tools/rule-migrate-119.php [--space=13] [--from=118] [--show=code] [--commit]\n");
    exit(0);
}

$show = is_string($options['show'] ?? null) ? $options['show'] : null;
$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 118);
$to = $from + 1;
$commit = isset($options['commit']);

const CLAWS_PENALTY_CODE_119 = 'natural-claws';
const HIDDEN_CLAWS_CODE_119 = 'hidden-claws';
const CLAWS_ITEM_CODE_119 = 'claws';
const CLAWS_CHECK_CODE_119 = 'check-hit';
const CLAWS_SOURCE_CODE_119 = 'claws';
const CLAWS_DESCRIPTION_119 = 'Когти вместо ногтей: по одному оружию «Когти» на каждую руку. '
    . 'Рука с когтями даёт помеху −1 на попадание оружием, удерживаемым в ней.';
const HIDDEN_CLAWS_DESCRIPTION_119 = 'Когти втягиваются в пальцы: '
    . 'помеха −1 на попадание оружием в руке с когтями снимается.';
const CLAWS_ITEM_DESCRIPTION_119 = 'Природное оружие руки: пока когти целы, удар когтями ничего не стоит '
    . 'и не требует отдельного предмета. Оружие, удерживаемое в руке с когтями, получает помеху −1 на попадание.'
    . "\n\nНе реализовано в механике: доплата 1 ОД за каждый 1 кг груза в этой руке "
    . '(с поправкой на размер Силы). Сломанные когти не запрещают удар, хотя по правилам это увечье на 4+d6 дней.';
const CLAWS_ITEM_NOTE_119 = 'Сложные свойства когтей описаны текстом: доплата ОД за груз, сломанные когти.';

/**
 * Документ с добавленным проверочным модификатором когтей.
 *
 * @param array<string, mixed> $spec Спека.
 * @param int $delta Сдвиг проверки.
 *
 * @return array<string, mixed> Спека.
 */
function clawsSpec119(array $spec, int $delta): array
{
    $effects = is_array($spec['action_effects'] ?? null) ? $spec['action_effects'] : [];
    $found = false;
    foreach ($effects as $effect) {
        if (
            is_array($effect)
            && ($effect['type'] ?? null) === 'current_action_check_modifier'
            && ($effect['source_code'] ?? null) === CLAWS_SOURCE_CODE_119
            && is_array($effect['check_codes'] ?? null)
            && in_array(CLAWS_CHECK_CODE_119, $effect['check_codes'], true)
        ) {
            $found = true;
        }
    }

    if (!$found) {
        $effects[] = [
            'type' => 'current_action_check_modifier',
            'check_codes' => [CLAWS_CHECK_CODE_119],
            'delta' => $delta,
            'source_code' => CLAWS_SOURCE_CODE_119,
            'min_occupy_hands' => 1,
        ];
    }

    $spec['action_effects'] = $effects;

    return $spec;
}

/**
 * Тело карточки когтей для ревизии 119.
 *
 * @param RuleVersionRecord $record Запись.
 * @param string $code Код карточки.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function clawsBody119(RuleVersionRecord $record, string $code): ?RuleVersionBody
{
    if ($code === CLAWS_PENALTY_CODE_119) {
        $description = CLAWS_DESCRIPTION_119;
        $note = $record->getContentNote();
        $delta = -1;
    } elseif ($code === HIDDEN_CLAWS_CODE_119) {
        $description = HIDDEN_CLAWS_DESCRIPTION_119;
        $note = '';
        $delta = 1;
    } else {
        return null;
    }

    $spec = clawsSpec119($record->getSpecDocument(), $delta);
    $changed = $spec !== $record->getSpecDocument()
        || $description !== $record->getDescription()
        || $note !== $record->getContentNote();
    if (!$changed) {
        return null;
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $description,
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        $note,
    );
}

/**
 * Тело предмета когтей для ревизии 119.
 *
 * @param RuleVersionRecord $record Запись.
 *
 * @return RuleVersionBody|null Тело или null, если менять нечего.
 */
function clawsItemBody119(RuleVersionRecord $record): ?RuleVersionBody
{
    $changed = $record->getDescription() !== CLAWS_ITEM_DESCRIPTION_119
        || $record->getContentNote() !== CLAWS_ITEM_NOTE_119;
    if (!$changed) {
        return null;
    }

    return new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        CLAWS_ITEM_DESCRIPTION_119,
        $record->getSpecDocument(),
        $record->getKeywordIds(),
        $record->getMechanics(),
        $record->getContentStatus(),
        CLAWS_ITEM_NOTE_119,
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
function currentCatalog119(mixed $locator, int $spaceId, array &$errors): ?RuleSpaceCatalog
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
$entries = [];
$stats = [
    'changed' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $code = $record->getCode();
    if ($code === CLAWS_PENALTY_CODE_119 || $code === HIDDEN_CLAWS_CODE_119) {
        $body = clawsBody119($record, $code);
    } elseif ($code === CLAWS_ITEM_CODE_119) {
        $body = clawsItemBody119($record);
    } else {
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    if ($body === null) {
        $stats['errors'][] = $code . ': менять нечего (повторная миграция?)';
        $entries[] = RuleCommitEntry::keep($record->getVersionId());
        continue;
    }

    $read = RuleSpecs::read($record->getType(), $body->getSpec());
    if ($read->isBroken()) {
        $stats['errors'][] = $code . ': ' . $read->getShapeKey();
    }

    if ($show === $code) {
        fwrite(STDOUT, json_encode($body->getSpec(), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);
    }

    $stats['changed'][] = $code;
    $entries[] = RuleCommitEntry::put($code, $body);
}

$catalog = currentCatalog119($locator, $spaceId, $stats['errors']);

fwrite(STDOUT, json_encode([
    'space' => $spaceId,
    'from' => $from,
    'to' => $to,
    'commit' => $commit,
    'stats' => $stats,
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL);

if ($stats['errors'] !== [] || $catalog === null) {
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
