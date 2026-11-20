<?php

declare(strict_types=1);

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;

$options = getopt('', ['space::', 'from::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-73.php [--space=13] [--from=72] [--commit]\n");
    exit(0);
}

$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 72);
$to = $from + 1;
$commit = isset($options['commit']);

$app = require dirname(__DIR__) . '/init.php';
$locator = $app->getLocator();
$spaces = $locator->get(IRuleSpaceContainer::class)->get(IRuleSpaces::class);
if (!$spaces instanceof IRuleSpaces) {
    fwrite(STDERR, "Не удалось получить сервис миров\n");
    exit(1);
}

$note = 'C73: временная цена «Поймать момент» — 3 ОД вместо 0. Навык нуждается в полном редизайне: '
    . 'после уклона с 3РУ он должен имитировать обычную атаку из листа итоговой стоимостью 3 ОД '
    . 'с одним преимуществом на атаку от обстоятельств.';

$slice = $spaces->getRevision($spaceId, $from);
$entries = [];
$stats = [
    'updated' => [],
    'kept' => 0,
    'errors' => [],
];
foreach ($slice->getItems() as $record) {
    if ($record->getCode() !== 'poymat-moment') {
        ++$stats['kept'];
        $entries[] = RuleCommitEntry::keep($record->getVersionId());

        continue;
    }

    $spec = $record->getSpecDocument();
    $components = is_array($spec['action_components'] ?? null) ? $spec['action_components'] : [];
    $changed = false;
    foreach ($components as $index => $component) {
        if (!is_array($component) || ($component['resource_code'] ?? null) !== 'action-points') {
            continue;
        }

        $components[$index]['amount'] = 3;
        $changed = true;
    }
    if (!$changed) {
        $stats['errors'][] = $record->getCode() . ': нет компонента action-points';
        $entries[] = RuleCommitEntry::keep($record->getVersionId());

        continue;
    }

    $spec['action_components'] = $components;
    $body = new RuleVersionBody(
        $record->getType(),
        $record->getName(),
        $record->getDescription(),
        $spec,
        $record->getKeywordIds(),
        $record->getMechanics(),
        'needs_work',
        $note,
    );
    $check = RuleSpecs::read($body->getType(), $body->getSpec());
    if ($check->isBroken()) {
        $stats['errors'][] = $record->getCode() . ': новая форма битая (' . $check->getShapeKey() . ')';
        $entries[] = RuleCommitEntry::keep($record->getVersionId());

        continue;
    }

    $stats['updated'][] = $record->getCode();
    $entries[] = RuleCommitEntry::put($record->getCode(), $body);
}

if ($stats['updated'] === []) {
    $stats['errors'][] = 'poymat-moment: карточка не найдена';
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

if (!$commit) {
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, null, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);
