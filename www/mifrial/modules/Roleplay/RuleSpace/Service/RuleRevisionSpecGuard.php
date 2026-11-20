<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\RuleSpace\Service;

use Mifrial\Roleplay\Rule\Dto\RuleCommitEntry;
use Mifrial\Roleplay\Rule\Dto\RuleVersionBody;
use Mifrial\Roleplay\Rule\Dto\RuleVersionRecord;
use Mifrial\Roleplay\Rule\Dto\Spec\RuleSpecRead;
use Mifrial\Roleplay\Rule\Interface\Service\IRules;
use Mifrial\Roleplay\Rule\Spec\RuleSpecs;
use Mifrial\Roleplay\Rule\Value\AbilitySpecManifest;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceInvalidException;
use Mifrial\Roleplay\RuleSpace\Exception\RuleSpaceSpecRejectedException;

/**
 * Отказ публикации, если spec состава битая.
 *
 * @phpstan-type Problem array{ruleCode: string, ruleName: string, messages: array<int, string>}
 * @phpstan-type CompositionEntry array{code: string, type: string, name: string, spec: array<string|int, mixed>}
 */
final class RuleRevisionSpecGuard
{
    private readonly RuleStateReferences $references;

    private readonly AbilitySpecManifest $manifest;

    /**
     * Создаёт проверку.
     *
     * @param IRules $rules Часы.
     * @param AbilitySpecManifest|null $manifest Общий манифест полей спеки.
     *
     * @return void
     */
    public function __construct(
        private readonly IRules $rules,
        ?AbilitySpecManifest $manifest = null,
    ) {
        $this->references = new RuleStateReferences();
        $this->manifest = $manifest ?? new AbilitySpecManifest();
    }

    /**
     * Проверяет put и keep состава.
     *
     * @param int $spaceId Мир.
     * @param array<int, RuleCommitEntry> $entries Состав.
     * @param int|null $expectedRevision База keep.
     *
     * @return void
     *
     * @throws RuleSpaceSpecRejectedException Если spec битая.
     * @throws RuleSpaceInvalidException Если keep без базы.
     */
    public function assertEntries(int $spaceId, array $entries, ?int $expectedRevision): void
    {
        $problems = [];
        $composition = [];
        $keepIds = [];
        foreach ($entries as $entry) {
            $this->collectEntry($entry, $problems, $composition, $keepIds);
        }

        $this->collectRecords($this->kept($spaceId, $keepIds, $expectedRevision), $problems, $composition);
        $this->assertComposition($problems, $composition);
    }

    /**
     * Проверяет уже разобранные версии.
     *
     * @param array<int, RuleVersionRecord> $records Версии.
     *
     * @return void
     *
     * @throws RuleSpaceSpecRejectedException Если spec битая.
     */
    public function assertRecords(array $records): void
    {
        $problems = [];
        $composition = [];
        $this->collectRecords($records, $problems, $composition);
        $this->assertComposition($problems, $composition);
    }

    /**
     * Разбирает пункт состава: put проверяет, keep копит id.
     *
     * @param RuleCommitEntry $entry Пункт.
     * @param array<int, Problem> $problems Проблемы.
     * @param array<int, CompositionEntry> $composition Состав.
     * @param array<int, int> $keepIds Id keep.
     *
     * @return void
     */
    private function collectEntry(
        RuleCommitEntry $entry,
        array &$problems,
        array &$composition,
        array &$keepIds,
    ): void {
        $body = $entry->getBody();
        $code = $entry->getCode();
        if ($body instanceof RuleVersionBody && is_string($code)) {
            $read = RuleSpecs::read($body->getType(), $body->getSpec());
            $this->append($problems, $code, $body->getName(), $read);
            if ($entry->isActive() && !$read->isBroken()) {
                $composition[] = [
                    'code' => $code,
                    'type' => $body->getType(),
                    'name' => $body->getName(),
                    'spec' => $body->getSpec(),
                ];
            }

            return;
        }

        $versionId = $entry->getVersionId();
        if ($versionId !== null) {
            $keepIds[] = $versionId;
        }
    }

    /**
     * Проверяет разобранные версии и копит состав.
     *
     * @param array<int, RuleVersionRecord> $records Версии.
     * @param array<int, Problem> $problems Проблемы.
     * @param array<int, CompositionEntry> $composition Состав.
     *
     * @return void
     */
    private function collectRecords(array $records, array &$problems, array &$composition): void
    {
        foreach ($records as $record) {
            $read = RuleSpecs::read($record->getType(), $record->getSpecSource());
            $this->append($problems, $record->getCode(), $record->getName(), $read);
            if (!$read->isBroken()) {
                $composition[] = [
                    'code' => $record->getCode(),
                    'type' => $record->getType(),
                    'name' => $record->getName(),
                    'spec' => $record->getSpecDocument(),
                ];
            }
        }
    }

    /**
     * Добавляет проблемы ссылок и бросает отказ, если что-то не так.
     *
     * @param array<int, Problem> $problems Проблемы.
     * @param array<int, CompositionEntry> $composition Состав.
     *
     * @return void
     *
     * @throws RuleSpaceSpecRejectedException Если spec битая.
     */
    private function assertComposition(array $problems, array $composition): void
    {
        $this->collectAbilityProblems($composition, $problems);
        foreach ($this->references->problems($composition) as $problem) {
            $problems[] = $problem;
        }

        if ($problems !== []) {
            throw new RuleSpaceSpecRejectedException($problems);
        }
    }

    /**
     * Проверяет поля и стоимость ОД у способностей состава.
     *
     * @param array<int, CompositionEntry> $composition Состав.
     * @param array<int, Problem> $problems Проблемы.
     *
     * @return void
     */
    private function collectAbilityProblems(array $composition, array &$problems): void
    {
        $turnResourceCode = $this->turnResourceCode($composition);
        foreach ($composition as $entry) {
            if ($entry['type'] !== 'ability') {
                continue;
            }

            $messages = $this->abilityMessages($entry['spec'], $turnResourceCode);
            if ($messages === []) {
                continue;
            }

            $problems[] = [
                'ruleCode' => $entry['code'],
                'ruleName' => $entry['name'],
                'messages' => $messages,
            ];
        }
    }

    /**
     * Находит код ходового ресурса: auto_add у правила-ресурса.
     *
     * @param array<int, CompositionEntry> $composition Состав.
     *
     * @return string|null Код или null.
     */
    private function turnResourceCode(array $composition): ?string
    {
        foreach ($composition as $entry) {
            if ($entry['type'] === 'resource' && ($entry['spec']['auto_add'] ?? false) === true) {
                return $entry['code'];
            }
        }

        return null;
    }

    /**
     * Собирает сообщения по одной способности.
     *
     * @param array<string|int, mixed> $spec Спека.
     * @param string|null $turnResourceCode Код ходового ресурса.
     *
     * @return array<int, string> Сообщения.
     */
    private function abilityMessages(array $spec, ?string $turnResourceCode): array
    {
        $type = $spec['type'] ?? null;
        if (!is_string($type)) {
            return [];
        }

        $messages = $this->unsupportedFieldMessages($spec, $type);
        if ($turnResourceCode === null) {
            return $messages;
        }

        if (in_array($type, ['action', 'spell'], true)) {
            $costs = $spec['action_components'] ?? [];
            if (!$this->hasActionPointCost($costs, $turnResourceCode)) {
                $messages[] = 'spec.action_points_cost';
            }
        }

        if ($type === 'process') {
            $messages = array_merge($messages, $this->processCostMessages($spec, $turnResourceCode));
        }

        return $messages;
    }

    /**
     * Неизвестные для типа поля спеки.
     *
     * @param array<string|int, mixed> $spec Спека.
     * @param string $type Тип способности.
     *
     * @return array<int, string> Сообщения.
     */
    private function unsupportedFieldMessages(array $spec, string $type): array
    {
        $byType = $this->manifest->byType();
        if (!isset($byType[$type]) || !is_array($byType[$type])) {
            return [];
        }

        $allowed = $type === 'group'
            ? array_fill_keys(['type', ...$byType[$type]], true)
            : array_fill_keys([...$this->manifest->shared(), ...$byType[$type]], true);
        $messages = [];
        foreach ($spec as $key => $value) {
            if (is_string($key) && !isset($allowed[$key]) && $value !== null && $value !== []) {
                $messages[] = 'spec.unsupported_field.' . $key;
            }
        }

        return $messages;
    }

    /**
     * Проверяет стоимость шагов процесса.
     *
     * @param array<string|int, mixed> $spec Спека.
     * @param string $turnResourceCode Код ходового ресурса.
     *
     * @return array<int, string> Сообщения.
     */
    private function processCostMessages(array $spec, string $turnResourceCode): array
    {
        $process = $spec['process'] ?? [];
        $steps = is_array($process) ? ($process['steps'] ?? []) : [];
        if (!is_array($steps)) {
            return [];
        }

        foreach ($steps as $step) {
            if (is_array($step) && !$this->hasActionPointCost($step['costs'] ?? [], $turnResourceCode)) {
                return ['spec.step_action_points_cost'];
            }
        }

        return [];
    }

    /**
     * Есть ли в компонентах оплата ходового ресурса не менее 1.
     *
     * @param mixed $costs Компоненты или цены шага.
     * @param string $turnResourceCode Код ходового ресурса.
     *
     * @return bool true, если есть.
     */
    private function hasActionPointCost(mixed $costs, string $turnResourceCode): bool
    {
        if (!is_array($costs)) {
            return false;
        }

        foreach ($costs as $cost) {
            if (!is_array($cost) || ($cost['resource_code'] ?? null) !== $turnResourceCode) {
                continue;
            }

            if (($this->amountValue($cost['amount'] ?? null) ?? 0) >= 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Числовое значение amounts компонента.
     *
     * @param mixed $amount Значение.
     *
     * @return float|null Число или null.
     */
    private function amountValue(mixed $amount): ?float
    {
        if (is_int($amount) || is_float($amount)) {
            return (float) $amount;
        }

        if (!is_array($amount)) {
            return null;
        }

        if (isset($amount['base']) && is_numeric($amount['base'])) {
            return (float) $amount['base'];
        }

        if (($amount['type'] ?? null) === 'chosen') {
            return 1.0;
        }

        if (($amount['type'] ?? null) === 'turn' && is_numeric($amount['count'] ?? null)) {
            return (float) $amount['count'];
        }

        return null;
    }

    /**
     * Keep из базы.
     *
     * @param int $spaceId Мир.
     * @param array<int, int> $keepIds Id версий.
     * @param int|null $expectedRevision База.
     *
     * @return array<int, RuleVersionRecord> Версии.
     *
     * @throws RuleSpaceInvalidException Если keep без базы.
     */
    private function kept(int $spaceId, array $keepIds, ?int $expectedRevision): array
    {
        if ($keepIds === []) {
            return [];
        }

        if ($expectedRevision === null || $expectedRevision < 1) {
            throw new RuleSpaceInvalidException('Keep needs a published revision');
        }

        $byId = [];
        foreach ($this->rules->getRevision($spaceId, $expectedRevision)->getItems() as $record) {
            $byId[$record->getVersionId()] = $record;
        }

        $records = [];
        foreach ($keepIds as $versionId) {
            if (isset($byId[$versionId])) {
                $records[] = $byId[$versionId];
            }
        }

        return $records;
    }

    /**
     * Строка problem, если разбор отказал.
     *
     * @param array<int, array{ruleCode: string, ruleName: string, messages: array<int, string>}> $problems Список.
     * @param string $code Код.
     * @param string $name Имя.
     * @param RuleSpecRead $read Итог.
     *
     * @return void
     */
    private function append(array &$problems, string $code, string $name, RuleSpecRead $read): void
    {
        if (!$read->isBroken()) {
            return;
        }

        $key = $read->getShapeKey();
        $problems[] = [
            'ruleCode' => $code,
            'ruleName' => $name,
            'messages' => [$key === '' ? 'Rule spec shape is invalid' : 'spec.' . $key],
        ];
    }
}
