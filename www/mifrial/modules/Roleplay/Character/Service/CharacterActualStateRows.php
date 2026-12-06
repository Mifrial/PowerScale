<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassComplexityTooHigh
// phpcs:disable MifrialCodingStandard.Metrics.MethodQuality

use Mifrial\Roleplay\Character\Dto\CharacterResolvedRule;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateParameter;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Пишет sheet.states: putState дописывает строку, putDamageSplit заменяет остаток и прибавляет истощение.
 */
final class CharacterActualStateRows
{
    /**
     * Форма putState до среза. Чужой kind не трогает.
     *
     * @param mixed $operation Операция.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если ключи или код.
     */
    public function accept(mixed $operation): void
    {
        if (!is_array($operation) || ($operation['kind'] ?? null) !== 'putState') {
            return;
        }

        $keys = array_keys($operation);
        sort($keys);
        $code = $operation['stateRuleCode'] ?? null;
        if (!is_string($code) || $code === '') {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        foreach ($keys as $key) {
            $allowed = [
                'aided',
                'bandage',
                'boundSourceKey',
                'clotting',
                'dotTurnsLeft',
                'heldBy',
                'internal',
                'kind',
                'maim',
                'parameters',
                'stateRuleCode',
                'value',
            ];
            if (!in_array($key, $allowed, true)) {
                throw new CharacterInvalidException('Character patch operation is invalid');
            }
        }
    }

    /**
     * Форма patchState: id и хотя бы одно поле.
     *
     * @param mixed $operation Операция.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если ключи.
     */
    public function acceptPatch(mixed $operation): void
    {
        if (!is_array($operation) || ($operation['kind'] ?? null) !== 'patchState') {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        if (!$this->hasStateId($operation)) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        $fields = 0;
        foreach (array_keys($operation) as $key) {
            if ($key === 'kind' || $key === 'id') {
                continue;
            }

            $allowed = [
                'aided',
                'bandage',
                'clotting',
                'dotTurnsLeft',
                'heldBy',
                'internal',
                'maim',
                'parameters',
                'value',
            ];
            if (!in_array($key, $allowed, true)) {
                throw new CharacterInvalidException('Character patch operation is invalid');
            }

            $fields++;
        }

        if ($fields === 0) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }
    }

    /**
     * Форма removeState: kind и id.
     *
     * @param mixed $operation Операция.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если ключи.
     */
    public function acceptRemove(mixed $operation): void
    {
        if (
            !is_array($operation)
            || ($operation['kind'] ?? null) !== 'removeState'
            || !$this->hasStateId($operation)
        ) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        foreach (array_keys($operation) as $key) {
            if ($key !== 'kind' && $key !== 'id') {
                throw new CharacterInvalidException('Character patch operation is invalid');
            }
        }
    }

    /**
     * Форма putDamageSplit до среза. Чужой kind не трогает.
     *
     * @param mixed $operation Операция.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если ключи, остаток или частное.
     */
    public function acceptDamage(mixed $operation): void
    {
        if (!is_array($operation) || ($operation['kind'] ?? null) !== 'putDamageSplit') {
            return;
        }

        $this->damageOf($operation);
    }

    /**
     * Список после putState и putDamageSplit в порядке операций.
     *
     * @param array<string, mixed> $sheet Снимок.
     * @param array $operations Список.
     * @param CharacterRuleSlice $slice Срез ревизии.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если карточка, список или значение.
     */
    public function append(array $sheet, array $operations, CharacterRuleSlice $slice): array
    {
        foreach ($operations as $operation) {
            if (is_array($operation) && ($operation['kind'] ?? null) === 'putState') {
                $sheet = $this->appendOne($sheet, $operation, $slice);
            }

            if (is_array($operation) && ($operation['kind'] ?? null) === 'putDamageSplit') {
                $sheet = $this->splitOne($sheet, $operation, $slice);
            }

            if (is_array($operation) && ($operation['kind'] ?? null) === 'patchState') {
                $sheet = $this->patchOne($sheet, $operation, $slice);
            }

            if (is_array($operation) && ($operation['kind'] ?? null) === 'removeState') {
                $sheet = $this->removeOne($sheet, $operation);
            }
        }

        return $sheet;
    }

    /**
     * Снимает строки без уникального id. Создавать такие нельзя.
     *
     * @param array<string, mixed> $sheet Снимок.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если ключ не список.
     */
    public function withoutUnidentified(array $sheet): array
    {
        if (!array_key_exists('states', $sheet)) {
            return $sheet;
        }

        $states = $sheet['states'];
        if (!is_array($states) || !array_is_list($states)) {
            throw new CharacterInvalidException('Character states shape is invalid');
        }

        $kept = [];
        foreach ($states as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            if (is_int($id) && $id >= 1) {
                $kept[] = $row;
            }
        }

        $sheet['states'] = $kept;

        return $sheet;
    }

    /**
     * Одна строка в конец списка.
     *
     * @param array<string, mixed> $sheet Снимок.
     * @param array $operation Уже принятая форма.
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если карточка или значение.
     */
    private function appendOne(array $sheet, array $operation, CharacterRuleSlice $slice): array
    {
        $code = $operation['stateRuleCode'];
        $rows = $this->rowsOf($sheet);
        $spec = $this->specOf($slice, $code);
        $this->assertMaimKey($operation, $spec);
        if ($this->isSuppressed($rows, $slice, $code)) {
            return $sheet;
        }

        $row = $this->row($code, $operation, $spec);
        $aggregation = $spec->getAggregation();
        if ($aggregation === 'set') {
            return $this->putUnique($sheet, $rows, $code, $row, $operation, $spec);
        }

        $index = ($aggregation === 'sum' || $aggregation === 'max') ? $this->firstRow($rows, $code) : null;
        if ($index !== null) {
            $existing = $rows[$index];
            $existingId = is_array($existing) ? ($existing['id'] ?? null) : null;
            $row['id'] = is_int($existingId) && $existingId >= 1 ? $existingId : $this->nextId($rows);
            if (isset($existing['value'], $row['value'])) {
                $row['value'] = $this->clampValue(
                    $this->mergedValue($existing['value'], $row['value'], $aggregation),
                    $spec,
                );
            }

            $row = $this->withParameters(
                $row,
                $operation['parameters'] ?? null,
                $spec,
                is_array($existing['parameters'] ?? null) ? $existing['parameters'] : [],
                false,
            );
            $rows[$index] = $row;
            $sheet['states'] = $rows;

            return $sheet;
        }

        $row = $this->withParameters(
            $row,
            $operation['parameters'] ?? null,
            $spec,
            [],
            true,
        );
        $row['id'] = $this->nextId($rows);
        $rows[] = $row;
        $sheet['states'] = $rows;

        return $sheet;
    }

    /**
     * putState для set: значение заменяет строку, ноль снимает состояние.
     *
     * @param array<string, mixed> $sheet Снимок.
     * @param array<int, mixed> $rows Строки листа.
     * @param string $code Код.
     * @param array<string, mixed> $row Новая строка.
     * @param array $operation Операция.
     * @param StateSpec $spec Карточка.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если параметры неверны.
     */
    private function putUnique(
        array $sheet,
        array $rows,
        string $code,
        array $row,
        array $operation,
        StateSpec $spec,
    ): array {
        $index = $this->firstRow($rows, $code);
        $existing = $index === null ? null : $rows[$index];
        $existingId = is_array($existing) ? ($existing['id'] ?? null) : null;
        $row['id'] = is_int($existingId) && $existingId >= 1 ? $existingId : $this->nextId($rows);
        $row = $this->withParameters(
            $row,
            $operation['parameters'] ?? null,
            $spec,
            is_array($existing['parameters'] ?? null) ? $existing['parameters'] : [],
            $index === null,
        );

        $value = $row['value'] ?? null;
        $sheet['states'] = $this->replaceCodeRows($rows, $code, $row, is_int($value) && $value === 0);

        return $sheet;
    }

    /**
     * Одна строка кода: замена на месте первой, дубли удаляются; drop снимает.
     *
     * @param array<int, mixed> $rows Строки.
     * @param string $code Код.
     * @param array<string, mixed> $row Новая строка.
     * @param bool $drop true — снять состояние.
     *
     * @return array<int, mixed> Строки.
     */
    private function replaceCodeRows(array $rows, string $code, array $row, bool $drop): array
    {
        $result = [];
        $placed = false;
        foreach ($rows as $existing) {
            if (!is_array($existing) || ($existing['stateRuleCode'] ?? null) !== $code) {
                $result[] = $existing;
                continue;
            }

            if (!$drop && !$placed) {
                $result[] = $row;
                $placed = true;
            }
        }

        if (!$drop && !$placed) {
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Активное состояние уже подавляет это.
     *
     * @param array<int, mixed> $rows Строки листа.
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код кладёмого состояния.
     *
     * @return bool true, если состояние получить нельзя.
     */
    private function isSuppressed(array $rows, CharacterRuleSlice $slice, string $code): bool
    {
        foreach ($rows as $row) {
            $active = is_array($row) ? ($row['stateRuleCode'] ?? null) : null;
            $spec = is_string($active) ? $slice->findLive($active)?->getSpec() : null;
            if ($spec instanceof StateSpec && in_array($code, $spec->getSuppressedStateCodes(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Сумма или максимум значения.
     *
     * @param mixed $current Лежащее.
     * @param mixed $incoming Новое.
     * @param string $aggregation sum или max.
     *
     * @return mixed Значение.
     */
    private function mergedValue(mixed $current, mixed $incoming, string $aggregation): mixed
    {
        if (is_int($current) && is_int($incoming)) {
            return $aggregation === 'max' ? max($current, $incoming) : $current + $incoming;
        }

        $currentBase = is_array($current) ? ($current['base'] ?? null) : null;
        $currentSize = is_array($current) ? ($current['size'] ?? null) : null;
        $incomingBase = is_array($incoming) ? ($incoming['base'] ?? null) : null;
        $incomingSize = is_array($incoming) ? ($incoming['size'] ?? null) : null;
        if (!is_int($currentBase) || !is_int($currentSize) || !is_int($incomingBase) || !is_int($incomingSize)) {
            return $incoming;
        }

        if ($aggregation === 'max') {
            return $incomingBase > $currentBase ? $incoming : $current;
        }

        if ($currentSize !== $incomingSize) {
            return $incoming;
        }

        return ['base' => $currentBase + $incomingBase, 'size' => $currentSize];
    }

    /**
     * Живая карточка state.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код.
     *
     * @return StateSpec Spec.
     *
     * @throws CharacterInvalidException Если карточки нет или это не state.
     */
    private function specOf(CharacterRuleSlice $slice, string $code): StateSpec
    {
        if ($slice->hasTombstone($code)) {
            throw new CharacterInvalidException('Character state is tombstoned');
        }

        $rule = $slice->findLive($code);
        $spec = $rule?->getSpec();
        if ($rule === null || $rule->getType() !== 'state' || !$spec instanceof StateSpec) {
            throw new CharacterInvalidException('Character state was not found');
        }

        return $spec;
    }

    /**
     * Строка листа по value_type.
     *
     * @param string $code Код.
     * @param array $operation Операция.
     * @param StateSpec $spec Карточка.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws CharacterInvalidException Если значение не по типу.
     */
    private function row(string $code, array $operation, StateSpec $spec): array
    {
        $valueType = $spec->getValueType();
        if ($valueType === 'flag') {
            return $this->flagRow($code, $operation);
        }

        if ($valueType === 'number') {
            $row = $this->numberRow($code, $operation);
            $row['value'] = $this->clampValue($row['value'], $spec);

            return $row;
        }

        if ($valueType === 'dimensional') {
            return $this->withWoundSidecar(
                $operation,
                ['stateRuleCode' => $code, 'value' => $this->dimensional($operation)],
            );
        }

        throw new CharacterInvalidException('Character state value is invalid');
    }

    /**
     * Flag без value.
     *
     * @param string $code Код.
     * @param array $operation Операция.
     *
     * @return array{stateRuleCode: string} Строка.
     *
     * @throws CharacterInvalidException Если value передан.
     */
    private function flagRow(string $code, array $operation): array
    {
        if (array_key_exists('value', $operation)) {
            throw new CharacterInvalidException('Character state value is invalid');
        }

        return $this->withWoundSidecar($operation, ['stateRuleCode' => $code]);
    }

    /**
     * Number с целым value.
     *
     * @param string $code Код.
     * @param array $operation Операция.
     *
     * @return array{stateRuleCode: string, value: int} Строка.
     *
     * @throws CharacterInvalidException Если value не int.
     */
    private function numberRow(string $code, array $operation): array
    {
        $value = $operation['value'] ?? null;
        if (!is_int($value)) {
            throw new CharacterInvalidException('Character state value is invalid');
        }

        return $this->withWoundSidecar($operation, ['stateRuleCode' => $code, 'value' => $value]);
    }

    /**
     * Dimensional: base и size.
     *
     * @param array $operation Операция.
     *
     * @return array{base: int, size: int} Значение.
     *
     * @throws CharacterInvalidException Если форма чужая.
     */
    private function dimensional(array $operation): array
    {
        $value = $operation['value'] ?? null;
        $keys = is_array($value) ? array_keys($value) : [];
        sort($keys);
        $base = is_array($value) ? ($value['base'] ?? null) : null;
        $size = is_array($value) ? ($value['size'] ?? null) : null;
        if ($keys !== ['base', 'size'] || !is_int($base) || !is_int($size)) {
            throw new CharacterInvalidException('Character state value is invalid');
        }

        return ['base' => $base, 'size' => $size];
    }

    /**
     * Остаток и частное одной операции.
     *
     * @param array<string, mixed> $sheet Снимок.
     * @param array $operation Уже принятая форма.
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если карточка, список или значение.
     */
    private function splitOne(array $sheet, array $operation, CharacterRuleSlice $slice): array
    {
        $damage = $this->damageOf($operation);
        $remainder = $this->markedRule($slice, true);
        $exhaustion = $this->markedRule($slice, false);
        if ($remainder['code'] === $exhaustion['code']) {
            throw new CharacterInvalidException('Character state was not found');
        }

        $this->assertValueType($remainder['spec'], 'dimensional');
        $this->assertValueType($exhaustion['spec'], 'number');
        $rows = $this->rowsOf($sheet);
        $remainderIndex = $this->onlyRow($rows, $remainder['code']);
        $exhaustionIndex = $this->onlyRow($rows, $exhaustion['code']);
        $nextExhaustion = $this->exhaustionValue($rows, $exhaustionIndex, $damage['quotient']);
        $rows = $this->putRow($rows, $remainderIndex, $remainder['code'], $damage['remainder']);
        if ($nextExhaustion !== null) {
            $rows = $this->putRow($rows, $exhaustionIndex, $exhaustion['code'], $nextExhaustion);
        }

        $sheet['states'] = $rows;

        return $sheet;
    }

    /**
     * Ключи putDamageSplit и уже посчитанные числа.
     *
     * @param mixed $operation Операция.
     *
     * @return array{remainder: array{base: int, size: int}, quotient: int} Числа.
     *
     * @throws CharacterInvalidException Если форма чужая.
     */
    private function damageOf(mixed $operation): array
    {
        $keys = is_array($operation) ? array_keys($operation) : [];
        sort($keys);
        $remainder = is_array($operation) ? ($operation['remainder'] ?? null) : null;
        $remainderKeys = is_array($remainder) ? array_keys($remainder) : [];
        sort($remainderKeys);
        $base = is_array($remainder) ? ($remainder['base'] ?? null) : null;
        $size = is_array($remainder) ? ($remainder['size'] ?? null) : null;
        $quotient = is_array($operation) ? ($operation['quotient'] ?? null) : null;
        $shaped = $keys === ['kind', 'quotient', 'remainder'] && ($operation['kind'] ?? null) === 'putDamageSplit';
        $numbers = $remainderKeys === ['base', 'size'] && is_int($base) && is_int($size) && is_int($quotient);
        if (!$shaped || !$numbers) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        return ['remainder' => ['base' => $base, 'size' => $size], 'quotient' => $quotient];
    }

    /**
     * Единственная живая карточка флага.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param bool $remainder true — остаток, false — истощение.
     *
     * @return array{code: string, spec: StateSpec} Карточка.
     *
     * @throws CharacterInvalidException Если карточки нет или их две.
     */
    private function markedRule(CharacterRuleSlice $slice, bool $remainder): array
    {
        $found = null;
        foreach ($slice->getLiveRules() as $rule) {
            $found = $this->keepMarked($found, $rule, $remainder);
        }

        if ($found === null) {
            throw new CharacterInvalidException('Character state was not found');
        }

        return $found;
    }

    /**
     * Учитывает карточку, если флаг включён.
     *
     * @param array{code: string, spec: StateSpec}|null $found Уже найденная.
     * @param mixed $rule Пункт среза.
     * @param bool $remainder true — остаток.
     *
     * @return array{code: string, spec: StateSpec}|null Карточка или прежняя.
     *
     * @throws CharacterInvalidException Если флаг встретился второй раз.
     */
    private function keepMarked(array|null $found, mixed $rule, bool $remainder): array|null
    {
        if (!$rule instanceof CharacterResolvedRule) {
            return $found;
        }

        $spec = $rule->getSpec();
        if ($rule->getType() !== 'state' || !$spec instanceof StateSpec || !$this->hasMark($spec, $remainder)) {
            return $found;
        }

        if ($found !== null) {
            throw new CharacterInvalidException('Character state was not found');
        }

        return ['code' => $rule->getCode(), 'spec' => $spec];
    }

    /**
     * Флаг остатка или истощения.
     *
     * @param StateSpec $spec Карточка.
     * @param bool $remainder true — остаток.
     *
     * @return bool true, если флаг включён.
     */
    private function hasMark(StateSpec $spec, bool $remainder): bool
    {
        return $remainder ? $spec->isDamageRemainder() : $spec->isDamageExhaustion();
    }

    /**
     * value_type карточки.
     *
     * @param StateSpec $spec Карточка.
     * @param string $expected Ожидаемый тип.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если тип другой.
     */
    private function assertValueType(StateSpec $spec, string $expected): void
    {
        if ($spec->getValueType() !== $expected) {
            throw new CharacterInvalidException('Character state value is invalid');
        }
    }

    /**
     * Единственная строка кода или null.
     *
     * @param array<int, mixed> $rows Строки.
     * @param string $code Код.
     *
     * @return int|null Индекс.
     *
     * @throws CharacterInvalidException Если код встретился второй раз.
     */
    private function onlyRow(array $rows, string $code): int|null
    {
        $found = null;
        foreach ($rows as $index => $row) {
            if (!is_array($row) || ($row['stateRuleCode'] ?? null) !== $code) {
                continue;
            }

            if ($found !== null) {
                throw new CharacterInvalidException('Character state was not found');
            }

            $found = $index;
        }

        return $found;
    }

    /**
     * Первая строка кода.
     *
     * @param array<int, mixed> $rows Строки.
     * @param string $code Код.
     *
     * @return int|null Индекс.
     */
    private function firstRow(array $rows, string $code): int|null
    {
        foreach ($rows as $index => $row) {
            if (is_array($row) && ($row['stateRuleCode'] ?? null) === $code) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Новое истощение. Ноль — строку не менять.
     *
     * @param array<int, mixed> $rows Строки.
     * @param int|null $index Индекс или null.
     * @param int $quotient Частное.
     *
     * @return int|null Значение или null, если писать нечего.
     *
     * @throws CharacterInvalidException Если лежащее значение не int.
     */
    private function exhaustionValue(array $rows, int|null $index, int $quotient): int|null
    {
        if ($index === null) {
            return $quotient === 0 ? null : $quotient;
        }

        $row = $rows[$index];
        $value = is_array($row) ? ($row['value'] ?? null) : null;
        if (!is_int($value)) {
            throw new CharacterInvalidException('Character state value is invalid');
        }

        if ($quotient === 0) {
            return null;
        }

        return $value + $quotient;
    }

    /**
     * Замена на индексе или новая строка в конце.
     *
     * @param array<int, mixed> $rows Строки.
     * @param int|null $index Индекс или null.
     * @param string $code Код.
     * @param int|array{base: int, size: int} $value Значение.
     *
     * @return array<int, mixed> Строки.
     */
    private function putRow(array $rows, int|null $index, string $code, int|array $value): array
    {
        $row = ['stateRuleCode' => $code, 'value' => $value];
        if ($index === null) {
            $row['id'] = $this->nextId($rows);
            $rows[] = $row;

            return $rows;
        }

        $existing = $rows[$index];
        $existingId = is_array($existing) ? ($existing['id'] ?? null) : null;
        $row['id'] = is_int($existingId) && $existingId >= 1 ? $existingId : $this->nextId($rows);
        $rows[$index] = $row;

        return $rows;
    }

    /**
     * Параметры экземпляра: входящие поверх лежащих, затем дефолты схемы.
     *
     * @param array<string, mixed> $row Строка.
     * @param mixed $incoming Параметры операции или null.
     * @param StateSpec $spec Карточка.
     * @param array<string, mixed> $existing Лежащие параметры.
     * @param bool $creating Новая строка.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws CharacterInvalidException Если код, тип или граница неверны.
     */
    private function withParameters(
        array $row,
        mixed $incoming,
        StateSpec $spec,
        array $existing,
        bool $creating,
    ): array {
        $parameters = $existing;
        foreach ($this->incomingParameters($incoming) as $code => $value) {
            $parameter = $this->parameterOf($spec, $code);
            $dotReserved = in_array($code, ['period_left', 'delay'], true) && $this->hasDamageOverTime($spec);
            if ($parameter === null && !$dotReserved) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            if ($parameter !== null) {
                $this->assertParameter($spec, $parameter, $value, $creating);
            }

            if ($dotReserved && $parameter === null && (!is_int($value) || $value < 0)) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            $parameters[$code] = $value;
        }

        foreach ($spec->getParameters() as $parameter) {
            $code = $parameter->getCode();
            if (array_key_exists($code, $parameters)) {
                $this->assertParameter($spec, $parameter, $parameters[$code], $creating);
                continue;
            }

            if ($parameter->isRequired() && !$parameter->hasDefault()) {
                throw new CharacterInvalidException('Character state parameter is required');
            }

            if ($parameter->hasDefault()) {
                $parameters[$code] = $parameter->getDefault();
            }
        }

        if ($parameters !== []) {
            $row['parameters'] = $parameters;
        }

        return $row;
    }

    /**
     * Входящие параметры как map.
     *
     * @param mixed $incoming Значение.
     *
     * @return array<string, mixed> Параметры.
     *
     * @throws CharacterInvalidException Если форма чужая.
     */
    private function incomingParameters(mixed $incoming): array
    {
        if ($incoming === null) {
            return [];
        }

        if (!is_array($incoming) || ($incoming !== [] && array_is_list($incoming))) {
            throw new CharacterInvalidException('Character state parameters are invalid');
        }

        return $incoming;
    }

    /**
     * Параметр схемы по коду.
     *
     * @param StateSpec $spec Карточка.
     * @param string $code Код.
     *
     * @return StateParameter|null Параметр.
     */
    private function parameterOf(StateSpec $spec, string $code): ?StateParameter
    {
        foreach ($spec->getParameters() as $parameter) {
            if ($parameter->getCode() === $code) {
                return $parameter;
            }
        }

        return null;
    }

    /**
     * Проверка типа и границ параметра.
     *
     * @param StateSpec $spec Карточка.
     * @param StateParameter $parameter Параметр.
     * @param mixed $value Значение.
     * @param bool $creating Новая строка.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если тип или граница неверны.
     */
    private function assertParameter(StateSpec $spec, StateParameter $parameter, mixed $value, bool $creating): void
    {
        $type = $parameter->getType();
        if ($type === 'int') {
            if (!is_int($value)) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            $this->assertBounds($parameter, $value);

            return;
        }

        if ($type === 'duration') {
            if ($value !== null && (!is_int($value) || ($creating && $value < 1) || (!$creating && $value < 0))) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            return;
        }

        if ($type === 'bool') {
            if (!is_bool($value)) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            return;
        }

        if ($type === 'string' || $type === 'damage_type') {
            if (!is_string($value)) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            return;
        }

        if ($type === 'holder') {
            $this->assertHolder($value);

            return;
        }

        if ($type === 'periodicity' || $type === 'decay' || $type === 'dimensional') {
            $this->assertStructured($type, $value);

            return;
        }

        if ($type === 'code') {
            $this->assertCodes($spec, $parameter, $value);

            return;
        }

        throw new CharacterInvalidException('Character state parameter is invalid');
    }

    /**
     * Коды каталога: список непустых строк без повторов в пределах max_choices.
     * null — выбор не задан (дефолт схемы).
     *
     * @param StateSpec $spec Карточка.
     * @param StateParameter $parameter Параметр.
     * @param mixed $value Значение.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если форма, код или длина неверны.
     */
    private function assertCodes(StateSpec $spec, StateParameter $parameter, mixed $value): void
    {
        if ($value === null) {
            return;
        }

        if (!is_array($value) || !array_is_list($value)) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }

        $max = $parameter->getMaxChoices();
        if ($max !== null && count($value) > $max) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }

        $catalog = $spec->getEffectsByCode() + $spec->getTicksByCode();
        $seen = [];
        foreach ($value as $code) {
            if (!is_string($code) || $code === '' || isset($seen[$code]) || !isset($catalog[$code])) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            $seen[$code] = true;
        }
    }

    /**
     * Границы числа.
     *
     * @param StateParameter $parameter Параметр.
     * @param int $value Значение.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если выход за границы.
     */
    private function assertBounds(StateParameter $parameter, int $value): void
    {
        if (
            ($parameter->getMin() !== null && $value < $parameter->getMin())
            || ($parameter->getMax() !== null && $value > $parameter->getMax())
        ) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }
    }

    /**
     * Держатель: null, строка или пара kind/id.
     *
     * @param mixed $value Значение.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если форма чужая.
     */
    private function assertHolder(mixed $value): void
    {
        if ($value === null || is_string($value)) {
            return;
        }

        if (!is_array($value) || array_is_list($value)) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }

        $kind = $value['kind'] ?? null;
        $id = $value['id'] ?? null;
        if (!is_string($kind) || $kind === '' || !is_int($id) || $id < 1) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }
    }

    /**
     * Структурные параметры periodicity/decay/dimensional.
     *
     * @param string $type Тип.
     * @param mixed $value Значение.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если форма чужая.
     */
    private function assertStructured(string $type, mixed $value): void
    {
        if ($type === 'dimensional' && $value instanceof DimensionalNumber) {
            return;
        }

        if (!is_array($value) || array_is_list($value)) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }

        if ($type === 'dimensional') {
            if (!is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            return;
        }

        if ($type === 'periodicity') {
            $step = $value['step'] ?? null;
            if (
                ($value['kind'] ?? null) !== 'literal' || !is_int($value['value'] ?? null)
                || !is_string($step) || $step === ''
            ) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }

            return;
        }

        $kind = $value['kind'] ?? null;
        if (!in_array($kind, ['fixed', 'dimensional'], true)) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }

        if ($kind === 'fixed' && !is_int($value['value'] ?? null)) {
            throw new CharacterInvalidException('Character state parameter is invalid');
        }

        if ($kind === 'dimensional') {
            // Канон — {kind, base, size}; вложенный value оставлен для старых строк.
            $pair = is_array($value['value'] ?? null) ? $value['value'] : $value;
            if (!is_int($pair['base'] ?? null) || !is_int($pair['size'] ?? null)) {
                throw new CharacterInvalidException('Character state parameter is invalid');
            }
        }
    }

    /**
     * Есть тик периодического урона.
     *
     * @param StateSpec $spec Карточка.
     *
     * @return bool Значение.
     */
    private function hasDamageOverTime(StateSpec $spec): bool
    {
        foreach ($spec->getTicks() as $tick) {
            if ($tick instanceof DamageOverTimeTick) {
                return true;
            }
        }

        return false;
    }

    /**
     * Clamp числа карточки.
     *
     * @param int $value Значение.
     * @param StateSpec $spec Карточка.
     *
     * @return int Число.
     */
    private function clampValue(int $value, StateSpec $spec): int
    {
        if ($spec->getValueMin() !== null) {
            $value = max($value, $spec->getValueMin());
        }

        if ($spec->getValueMax() !== null) {
            $value = min($value, $spec->getValueMax());
        }

        return $value;
    }

    /**
     * Sidecar раны, если поля переданы.
     *
     * @param array<string, mixed> $operation Операция.
     * @param array<string, mixed> $row Строка значения.
     *
     * @return array<string, mixed> Строка.
     */
    private function withWoundSidecar(array $operation, array $row): array
    {
        foreach (['bandage', 'boundSourceKey', 'clotting', 'internal', 'aided', 'heldBy', 'maim'] as $field) {
            if (array_key_exists($field, $operation)) {
                $row[$field] = $operation[$field];
            }
        }

        return $row;
    }

    /**
     * Sidecar увечья только на карточке maim. Ключ опционален.
     *
     * @param array<string, mixed> $operation Операция.
     * @param StateSpec $spec Карточка.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если ключ или форма.
     */
    private function assertMaimKey(array $operation, StateSpec $spec): void
    {
        if (!array_key_exists('maim', $operation)) {
            return;
        }

        if (!$spec->isMaim()) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        $maim = $operation['maim'];
        $keys = is_array($maim) ? array_keys($maim) : [];
        $permanent = is_array($maim) ? ($maim['permanent'] ?? null) : null;
        if (!is_array($maim) || array_is_list($maim) || !is_bool($permanent)) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }

        foreach ($keys as $key) {
            if (!in_array($key, ['disfiguring', 'healTotal', 'healUnit', 'lethal', 'permanent'], true)) {
                throw new CharacterInvalidException('Character patch operation is invalid');
            }
        }

        if ($permanent) {
            return;
        }

        $healTotal = $maim['healTotal'] ?? null;
        $healUnit = $maim['healUnit'] ?? null;
        $units = ['days', 'decades', 'months', 'years'];
        if (!is_int($healTotal) || $healTotal < 1 || !is_string($healUnit) || !in_array($healUnit, $units, true)) {
            throw new CharacterInvalidException('Character patch operation is invalid');
        }
    }

    /**
     * Следующий id списка.
     *
     * @param array<int, mixed> $rows Строки.
     *
     * @return int Id.
     */
    private function nextId(array $rows): int
    {
        $max = 0;
        foreach ($rows as $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            if (is_int($id) && $id > $max) {
                $max = $id;
            }
        }

        return $max + 1;
    }

    /**
     * Патч строки по id.
     *
     * @param array<string, mixed> $sheet Снимок.
     * @param array<string, mixed> $operation Операция.
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если строки нет.
     */
    private function patchOne(array $sheet, array $operation, CharacterRuleSlice $slice): array
    {
        $rows = $this->rowsOf($sheet);
        $index = $this->indexById($rows, (int) $operation['id']);
        $code = $rows[$index]['stateRuleCode'] ?? null;
        if (!is_string($code) || $code === '') {
            throw new CharacterInvalidException('Character state was not found');
        }

        $spec = $this->specOf($slice, $code);
        $this->assertMaimKey($operation, $spec);

        foreach (['bandage', 'clotting', 'internal', 'aided', 'heldBy', 'dotTurnsLeft', 'maim'] as $field) {
            if (array_key_exists($field, $operation)) {
                $rows[$index][$field] = $operation[$field];
            }
        }

        if (array_key_exists('value', $operation)) {
            $rows[$index]['value'] = $this->patchValue($operation['value'], $spec);
        }

        $existingParameters = is_array($rows[$index]['parameters'] ?? null) ? $rows[$index]['parameters'] : [];
        $rows[$index] = $this->withParameters(
            $rows[$index],
            $operation['parameters'] ?? null,
            $spec,
            $existingParameters,
            false,
        );

        if ($spec->getAggregation() === 'set') {
            $value = $rows[$index]['value'] ?? null;
            $rows = $this->replaceCodeRows(
                $rows,
                $code,
                $rows[$index],
                is_int($value) && $value === 0,
            );
        }

        $sheet['states'] = $rows;

        return $sheet;
    }

    /**
     * Значение патча по типу карточки.
     *
     * @param mixed $value Значение.
     * @param StateSpec $spec Карточка.
     *
     * @return int|array{base: int, size: int} Значение.
     *
     * @throws CharacterInvalidException Если тип или форма чужие.
     */
    private function patchValue(mixed $value, StateSpec $spec): int|array
    {
        if ($spec->getValueType() === 'number') {
            if (!is_int($value)) {
                throw new CharacterInvalidException('Character state value is invalid');
            }

            return $this->clampValue($value, $spec);
        }

        if ($spec->getValueType() === 'dimensional') {
            $keys = is_array($value) ? array_keys($value) : [];
            sort($keys);
            $base = is_array($value) ? ($value['base'] ?? null) : null;
            $size = is_array($value) ? ($value['size'] ?? null) : null;
            if ($keys !== ['base', 'size'] || !is_int($base) || !is_int($size)) {
                throw new CharacterInvalidException('Character state value is invalid');
            }

            return ['base' => $base, 'size' => $size];
        }

        throw new CharacterInvalidException('Character state value is invalid');
    }

    /**
     * Удаление строки по id.
     *
     * @param array<string, mixed> $sheet Снимок.
     * @param array<string, mixed> $operation Операция.
     *
     * @return array<string, mixed> Sheet.
     *
     * @throws CharacterInvalidException Если строки нет.
     */
    private function removeOne(array $sheet, array $operation): array
    {
        $rows = $this->rowsOf($sheet);
        $index = $this->indexById($rows, (int) $operation['id']);
        array_splice($rows, $index, 1);
        $sheet['states'] = $rows;

        return $sheet;
    }

    /**
     * Уникальный id строки листа.
     *
     * @param array<string, mixed> $operation Операция.
     *
     * @return bool true, если id задан.
     */
    private function hasStateId(array $operation): bool
    {
        $id = $operation['id'] ?? null;

        return is_int($id) && $id >= 1;
    }

    /**
     * Индекс строки с id.
     *
     * @param array<int, mixed> $rows Строки.
     * @param int $id Id.
     *
     * @return int Индекс.
     *
     * @throws CharacterInvalidException Если строки нет или две.
     */
    private function indexById(array $rows, int $id): int
    {
        $found = null;
        foreach ($rows as $index => $row) {
            if (!is_array($row) || ($row['id'] ?? null) !== $id) {
                continue;
            }

            if ($found !== null) {
                throw new CharacterInvalidException('Character state was not found');
            }

            $found = $index;
        }

        if (!is_int($found)) {
            throw new CharacterInvalidException('Character state was not found');
        }

        return $found;
    }

    /**
     * Уже лежащий список или пустой.
     *
     * @param array<string, mixed> $sheet Снимок.
     *
     * @return array<int, mixed> Строки.
     *
     * @throws CharacterInvalidException Если ключ не список.
     */
    private function rowsOf(array $sheet): array
    {
        if (!array_key_exists('states', $sheet)) {
            return [];
        }

        $states = $sheet['states'];
        if (!is_array($states) || !array_is_list($states)) {
            throw new CharacterInvalidException('Character states shape is invalid');
        }

        return $states;
    }
}
