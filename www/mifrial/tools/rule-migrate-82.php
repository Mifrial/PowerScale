<?php

declare(strict_types=1);

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\RuleSpace\Interface\Container\IRuleSpaceContainer;
use Mifrial\Roleplay\RuleSpace\Interface\Service\IRuleSpaces;

// phpcs:disable PSR1.Files.SideEffects

$options = getopt('', ['space::', 'from::', 'commit', 'help']);
if (isset($options['help'])) {
    fwrite(STDOUT, "php tools/rule-migrate-82.php [--space=13] [--from=81] [--commit]\n");
    exit(0);
}

$spaceId = (int) ($options['space'] ?? 13);
$from = (int) ($options['from'] ?? 81);
$to = $from + 1;
$commit = isset($options['commit']);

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
$stats = [
    'added' => [],
    'errors' => [],
];

foreach ($slice->getItems() as $record) {
    $codes[$record->getCode()] = true;
    $entries[] = RuleCommitEntry::keep($record->getVersionId());
}

if (!isset($codes['voice-music'])) {
    $check = voiceMusicCheck();
    $read = RuleSpecs::read('check', $check);
    if ($read->isBroken()) {
        $stats['errors'][] = 'voice-music: ' . $read->getShapeKey();
    }

    $stats['added'][] = 'voice-music';
    $entries[] = RuleCommitEntry::put('voice-music', new RuleVersionBody(
        'check',
        'Проверка на Музицирование голосом',
        'Проверка на музицирование голосом: вокал, пение, звуковые эффекты.',
        $check,
        [],
        [],
        'needs_work',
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
    fwrite(STDERR, "Есть ошибки разбора; публикация остановлена.\n");
    exit(2);
}

if (!$commit) {
    exit(0);
}

$revision = $spaces->commit($spaceId, $entries, null, $from);
fwrite(STDOUT, 'Опубликована ревизия ' . $revision->getRevision() . PHP_EOL);

/**
 * Проверка музицирования голосом: наследник обычного музицирования.
 *
 * @return array<string, mixed> Спека проверки.
 */
function voiceMusicCheck(): array
{
    return [
        'type' => 'check',
        'parent_check_code' => 'check-music',
        'characteristic_code' => 'music',
        'allowed_modes' => 'both',
        'difficulty_input' => ['kind' => 'ask'],
    ];
}
