<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassComplexityTooHigh
// phpcs:disable MifrialCodingStandard.Metrics.MethodQuality
// Сборка эффективной проекции состояний; разбиение на сервисы дробит общий проход.

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\StateFieldPlan;
use Mifrial\Roleplay\Character\Dto\StateModifierSource;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\CheckSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DimensionalDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\FixedDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateDecay;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModify;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateModifyEffect;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Dto\StateRow;
use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use Mifrial\Roleplay\Rule\Service\StateDeclineGroup;
use Mifrial\Roleplay\Rule\Spec\StateEffects;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Считает `sheet.stateFields` — эффективную проекцию состояний.
 *
 * Реальные `sheet.states` не переписываются: проекция хранит значение,
 * tick-поля, параметры и damage-цепочку. `sum`/`max` дают одну строку и
 * `total`, `independent` — строку на каждую. Подавление и упадок здесь
 * только проекция; строки листа не удаляются.
 */
final class StateEffectiveFields
{
    /**
     * Создаёт расчёт.
     *
     * @param IFormulaEvaluations $evaluations Расчёт формул.
     * @param StateFieldModifiers $modifiers Композиция state_modify.
     *
     * @return void
     */
    public function __construct(
        private readonly IFormulaEvaluations $evaluations,
        private readonly StateFieldModifiers $modifiers,
    ) {
    }

    /**
     * Эффективная проекция листа.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Документ листа.
     * @param FormulaContext $context Сырой контекст характеристик и параметров.
     * @param array<int, StateModifierSource> $grants Пассивные гранты state_modify.
     *
     * @return array<string, mixed> stateFields.
     *
     * @throws CharacterInvalidException Если строки листа битые.
     * @throws RuleInvalidException Если формула модификатора неверна.
     */
    public function build(
        CharacterRuleSlice $slice,
        array $sheet,
        FormulaContext $context,
        array $grants = [],
    ): array {
        return $this->capture($slice, $sheet, $context, $grants)['fields'];
    }

    /**
     * Проекция и зафиксированный план `state_modify`.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Документ листа.
     * @param FormulaContext $context Сырой контекст характеристик и параметров.
     * @param array<int, StateModifierSource> $grants Пассивные гранты state_modify.
     *
     * @return array{fields: array<string, mixed>, plan: StateFieldPlan} Проекция и план.
     *
     * @throws CharacterInvalidException Если строки листа битые.
     * @throws RuleInvalidException Если формула модификатора неверна.
     */
    public function capture(
        CharacterRuleSlice $slice,
        array $sheet,
        FormulaContext $context,
        array $grants = [],
    ): array {
        $codes = $this->codes($slice, $sheet);
        $decline = $this->decline($slice);
        $suppressed = $this->suppressed($codes, $decline);
        $sources = $this->sources($codes, $suppressed, $grants);
        $codes = $this->withTargets($slice, $codes, $sources);
        $rows = $this->rows($codes, $suppressed);
        $modifiers = $this->modifiers($sources, $codes);
        $plan = $this->compile($codes, $rows, $modifiers, $context);
        $rows = $this->applyPlan($rows, $plan);

        return ['fields' => $this->document($rows), 'plan' => $plan];
    }

    /**
     * Пересчитывает проекцию по зафиксированному плану.
     *
     * Формулы `state_modify` не вычисляются повторно: меняются только базы.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Документ листа.
     * @param StateFieldPlan $plan План первого прохода.
     *
     * @return array<string, mixed> stateFields.
     *
     * @throws CharacterInvalidException Если строки листа битые.
     */
    public function reapply(CharacterRuleSlice $slice, array $sheet, StateFieldPlan $plan): array
    {
        $codes = $this->codes($slice, $sheet);
        $decline = $this->decline($slice);
        $suppressed = $this->suppressed($codes, $decline);
        foreach ($plan->getSpecs() as $code => $spec) {
            if (!isset($codes[$code])) {
                $codes[$code] = ['spec' => $spec, 'runtime' => false, 'rows' => []];
            }
        }

        $rows = $this->rows($codes, $suppressed);

        return $this->document($this->applyPlan($rows, $plan));
    }

    /**
     * Применяет зафиксированный план к строкам.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки.
     * @param StateFieldPlan $plan План.
     *
     * @return array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> Строки.
     */
    private function applyPlan(array $rows, StateFieldPlan $plan): array
    {
        $this->applyValue($rows, $plan);
        $this->applyRaises($rows);
        $this->applyTicks($rows, $plan);
        $this->applyDamageChains($rows, $plan);

        return $rows;
    }

    /**
     * Вклады `state_raise`: производные строки цели.
     *
     * Каждые `every` единиц источника дают единицу цели. Строка помечена
     * `derived` и `sourceRuleCode`, поэтому видна отдельно от собственных
     * записей цели и исчезает вместе с уменьшением источника.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки.
     *
     * @return void
     */
    private function applyRaises(array &$rows): void
    {
        $contributions = [];
        foreach ($rows as $code => $entry) {
            $total = $entry['total'];
            if (!is_int($total)) {
                continue;
            }

            foreach ($entry['spec']->getTicks() as $tick) {
                if (!$tick instanceof StateRaiseTick || $tick->getEvery() <= 0) {
                    continue;
                }

                $target = $tick->getTargetStateCode();
                if (!isset($rows[$target])) {
                    continue;
                }

                $value = max(0, intdiv(max(0, $total - $tick->getOffset()), $tick->getEvery()));
                if ($value <= 0) {
                    continue;
                }

                $contributions[$target][] = [
                    'stateRuleCode' => $target,
                    'derived' => true,
                    'parameters' => [],
                    'sourceRuleCode' => $code,
                    'value' => $value,
                ];
            }
        }

        foreach ($contributions as $target => $rowsToAdd) {
            $entry = &$rows[$target];
            if (($entry['rows'][0]['suppressed'] ?? false) === true) {
                unset($entry);
                continue;
            }

            foreach ($rowsToAdd as $row) {
                $entry['rows'][] = $row;
            }

            $entry['total'] = $this->total($entry['rows'], $entry['spec']);
            unset($entry);
        }
    }

    /**
     * Числовые цепочки всех модификаторов на момент начала прохода.
     *
     * @param array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> $codes Коды.
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки.
     * @param array<string, array<string, array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}>>> $modifiers Группы источников.
     * @param FormulaContext $context Контекст.
     *
     * @return StateFieldPlan План.
     *
     * @throws RuleInvalidException Если формула модификатора неверна.
     */
    private function compile(array $codes, array $rows, array $modifiers, FormulaContext $context): StateFieldPlan
    {
        $totals = $rows;
        $operations = ['value' => [], 'period' => [], 'damage' => [], 'decay' => []];
        foreach (array_keys($operations) as $field) {
            foreach ($codes as $code => $entry) {
                $sources = $modifiers[$code][$field] ?? [];
                if ($sources === [] || !isset($rows[$code])) {
                    continue;
                }

                $operations[$field][$code] = $this->compileField(
                    $code,
                    $field,
                    $sources,
                    $rows[$code],
                    $context,
                    $totals,
                );
            }
        }

        $damageChains = [];
        foreach ($codes as $entry) {
            foreach ($entry['spec']->getTicks() as $tick) {
                if (!$tick instanceof StateAddTick) {
                    continue;
                }

                $target = $tick->getTargetStateCode();
                if (!isset($rows[$target])) {
                    continue;
                }

                $sources = $modifiers[$target]['damage'] ?? [];
                if ($sources === []) {
                    continue;
                }

                $chain = $this->operations($sources, $target, 'damage', $rows[$target], $context, $totals);
                if ($chain !== []) {
                    $damageChains[$target] = $chain;
                }
            }
        }

        $specs = [];
        foreach ($codes as $code => $entry) {
            $specs[$code] = $entry['spec'];
        }

        return new StateFieldPlan($specs, $operations, $damageChains);
    }

    /**
     * Цепочки одного поля по строкам цели.
     *
     * @param string $code Код цели.
     * @param string $field Поле.
     * @param array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}> $sources Источники.
     * @param array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>} $target Цель.
     * @param FormulaContext $context Контекст.
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $totals Снимок.
     *
     * @return array{default: array<int, array{operation: string, value: int, decay?: array<string, mixed>}>, rows: array<string, array<int, array{operation: string, value: int, decay?: array<string, mixed>}>>} Цепочки.
     *
     * @throws RuleInvalidException Если формула модификатора неверна.
     */
    private function compileField(
        string $code,
        string $field,
        array $sources,
        array $target,
        FormulaContext $context,
        array $totals,
    ): array {
        $default = $this->operations($sources, $code, $field, $target, $context, $totals);
        if ($target['spec']->getAggregation() !== 'independent') {
            return ['default' => $default, 'rows' => []];
        }

        $rows = [];
        foreach ($target['rows'] as $row) {
            $rows[$this->rowKey($row)] = $this->operations(
                $sources,
                $code,
                $field,
                $target,
                $context,
                $totals,
                $row,
            );
        }

        return ['default' => $rows === [] ? $default : reset($rows), 'rows' => $rows];
    }

    /**
     * Идентичность строки для плана.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return string Ключ.
     */
    private function rowKey(array $row): string
    {
        $id = $row['id'] ?? null;
        if (is_int($id)) {
            return 'id:' . $id;
        }

        $runtimeId = $row['runtimeId'] ?? null;

        return is_string($runtimeId) && $runtimeId !== '' ? 'runtime:' . $runtimeId : '*';
    }

    /**
     * Строки проекции как массивы для читателей пассивных эффектов.
     *
     * @param array<string, mixed> $stateFields Проекция.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    public static function listRows(array $stateFields): array
    {
        $result = [];
        foreach ($stateFields as $code => $entry) {
            if (!is_array($entry) || !is_array($entry['rows'] ?? null)) {
                continue;
            }

            foreach ($entry['rows'] as $row) {
                if (is_array($row)) {
                    $row['stateRuleCode'] = $code;
                    $result[] = $row;
                }
            }
        }

        return $result;
    }

    /**
     * Строгий читатель эффективных строк листа.
     *
     * Ключ `stateFields` авторитетен, даже если он пуст. Если проекции нет,
     * а сырые `states` непусты, лист считается незавершённой миграцией:
     * молчаливое чтение сырых строк дало бы устаревшие эффекты.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<int, array<string, mixed>> Строки.
     *
     * @throws CharacterInvalidException Если `stateFields` нет при непустых `states`.
     */
    public static function effectiveRows(array $sheet): array
    {
        $fields = $sheet['stateFields'] ?? null;
        if (is_array($fields)) {
            return self::listRows($fields);
        }

        $states = $sheet['states'] ?? null;
        if (is_array($states) && $states !== []) {
            throw new CharacterInvalidException('Character state fields are missing');
        }

        return [];
    }

    /**
     * Эффективная величина строки для `per_unit` и `scale: sign`.
     *
     * Flag — 1, number — значение, dimensional — `toInteger`.
     *
     * @param array<string, mixed> $row Строка проекции.
     *
     * @return int Величина.
     */
    public static function magnitude(array $row): int
    {
        $value = $row['value'] ?? null;
        if (is_int($value)) {
            return $value;
        }

        if (is_array($value) && is_int($value['base'] ?? null) && is_int($value['size'] ?? null)) {
            return (new DimensionalNumber($value['base'], $value['size']))->toInteger();
        }

        return 1;
    }

    /**
     * Лист без эффективной проекции. Единственная точка вырезания на записи.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, mixed> Лист.
     */
    public static function withoutProjection(array $sheet): array
    {
        unset($sheet['stateFields'], $sheet['checkScopes'], $sheet['damageScopes']);

        return $sheet;
    }

    /**
     * Строки формулы из stateFields.
     *
     * @param array<string, mixed> $stateFields Проекция.
     *
     * @return array<string, array<int, StateRow>> Строки по коду.
     *
     * @throws CharacterInvalidException Если проекция битая.
     */
    public static function formulaRows(array $stateFields): array
    {
        $result = [];
        foreach ($stateFields as $code => $entry) {
            if (!is_array($entry) || !is_array($entry['rows'] ?? null)) {
                throw new CharacterInvalidException('Character state fields are invalid');
            }

            foreach ($entry['rows'] as $row) {
                if (!is_array($row)) {
                    throw new CharacterInvalidException('Character state fields are invalid');
                }

                $result[$code][] = self::formulaRow($code, $row);
            }
        }

        return $result;
    }

    /**
     * Итоги формулы из stateFields.
     *
     * @param array<string, mixed> $stateFields Проекция.
     *
     * @return array<string, int> Итоги по коду.
     */
    public static function formulaTotals(array $stateFields): array
    {
        $result = [];
        foreach ($stateFields as $code => $entry) {
            if (is_array($entry) && is_int($entry['total'] ?? null)) {
                $result[$code] = $entry['total'];
            }
        }

        return $result;
    }

    /**
     * Строка проекции для формулы.
     *
     * @param string $code Код.
     * @param array<string, mixed> $row Строка stateFields.
     *
     * @return StateRow Строка.
     */
    private static function formulaRow(string $code, array $row): StateRow
    {
        $value = $row['value'] ?? null;
        $parameters = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];

        return new StateRow(
            $code,
            is_int($value) ? $value : null,
            is_array($value) ? self::dimensional($value) : null,
            $parameters,
            ($row['derived'] ?? false) === true,
        );
    }

    /**
     * Размерное значение строки.
     *
     * @param mixed $value Значение.
     *
     * @return DimensionalNumber Число.
     */
    private static function dimensional(mixed $value): DimensionalNumber
    {
        $base = is_array($value) ? ($value['base'] ?? null) : null;
        $size = is_array($value) ? ($value['size'] ?? null) : null;
        if (!is_int($base) || !is_int($size)) {
            throw new CharacterInvalidException('Character state value is invalid');
        }

        return new DimensionalNumber($base, $size);
    }

    /**
     * Состояния листа, сгруппированные по коду.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> Коды.
     *
     * @throws CharacterInvalidException Если форма строк битая.
     */
    private function codes(CharacterRuleSlice $slice, array $sheet): array
    {
        $states = $sheet['states'] ?? [];
        if (!is_array($states) || !array_is_list($states)) {
            throw new CharacterInvalidException('Character states shape is invalid');
        }

        $codes = [];
        foreach ($states as $row) {
            if (!is_array($row)) {
                throw new CharacterInvalidException('Character states shape is invalid');
            }

            $code = $row['stateRuleCode'] ?? null;
            $spec = is_string($code) ? $slice->findLive($code)?->getSpec() : null;
            if (!is_string($code) || $code === '' || !$spec instanceof StateSpec) {
                continue;
            }

            $codes[$code]['spec'] = $spec;
            $codes[$code]['runtime'] = ($row['runtime'] ?? false) === true;
            $codes[$code]['rows'][] = $row;
        }

        ksort($codes);

        return $codes;
    }

    /**
     * Группа упадка из increase-проверок ревизии.
     *
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return StateDeclineGroup Группа.
     */
    private function decline(CharacterRuleSlice $slice): StateDeclineGroup
    {
        $checks = [];
        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->getSpec();
            if ($spec instanceof CheckSpec && $spec->getOutcomes() !== []) {
                $checks[] = $spec;
            }
        }

        return StateDeclineGroup::index($checks);
    }

    /**
     * Подавленные коды: чужие suppressed_state_codes и младшие ранги упадка.
     *
     * @param array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> $codes Коды.
     * @param StateDeclineGroup $decline Группа упадка.
     *
     * @return array<string, true> Коды.
     */
    private function suppressed(array $codes, StateDeclineGroup $decline): array
    {
        $suppressed = [];
        $changed = true;
        while ($changed) {
            $changed = false;
            foreach ($codes as $code => $entry) {
                if (isset($suppressed[$code])) {
                    continue;
                }

                foreach ($entry['spec']->getSuppressedStateCodes() as $target) {
                    if (!isset($suppressed[$target])) {
                        $suppressed[$target] = true;
                        $changed = true;
                    }
                }
            }
        }

        $top = 0;
        foreach ($codes as $code => $entry) {
            if (isset($suppressed[$code]) || $decline->rankOfState($code) === null) {
                continue;
            }

            $top = max($top, (int) $decline->rankOfState($code));
        }

        foreach ($codes as $code => $entry) {
            $rank = $decline->rankOfState($code);
            if ($rank !== null && $rank < $top) {
                $suppressed[$code] = true;
            }
        }

        return $suppressed;
    }

    /**
     * Эффективные строки по коду.
     *
     * @param array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> $codes Коды.
     * @param array<string, true> $suppressed Подавленные коды.
     *
     * @return array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> Строки.
     *
     * @throws CharacterInvalidException Если значение строки битое.
     */
    private function rows(array $codes, array $suppressed): array
    {
        $result = [];
        foreach ($codes as $code => $entry) {
            $spec = $entry['spec'];
            $rawRows = $entry['rows'];
            usort($rawRows, $this->rowOrder(...));
            $isSuppressed = isset($suppressed[$code]);
            $merged = $spec->getAggregation() !== 'independent';
            $rows = [];
            if ($rawRows !== []) {
                $rows = $merged ? [$this->merge($code, $rawRows, $spec)] : $this->separate($code, $rawRows, $spec);
            }

            foreach ($rows as &$row) {
                $row['spec'] = $spec;
                $row['suppressed'] = $isSuppressed;
            }

            unset($row);
            $result[$code] = [
                'spec' => $spec,
                'total' => $isSuppressed ? 0 : $this->total($rows, $spec),
                'rows' => $rows,
            ];
        }

        return $result;
    }

    /**
     * Порядок строк: id, затем runtimeId, затем позиция.
     *
     * @param array<string, mixed> $left Левая.
     * @param array<string, mixed> $right Правая.
     *
     * @return int Сравнение.
     */
    private function rowOrder(array $left, array $right): int
    {
        $leftId = is_int($left['id'] ?? null) ? $left['id'] : null;
        $rightId = is_int($right['id'] ?? null) ? $right['id'] : null;
        if ($leftId !== null && $rightId !== null && $leftId !== $rightId) {
            return $leftId <=> $rightId;
        }

        if ($leftId !== null && $rightId === null) {
            return -1;
        }

        if ($leftId === null && $rightId !== null) {
            return 1;
        }

        return strcmp(
            is_string($left['runtimeId'] ?? null) ? $left['runtimeId'] : '',
            is_string($right['runtimeId'] ?? null) ? $right['runtimeId'] : '',
        );
    }

    /**
     * Одна строка для sum/max/flag.
     *
     * @param string $code Код.
     * @param array<int, array<string, mixed>> $rawRows Сырые строки.
     * @param StateSpec $spec Карточка.
     *
     * @return array<string, mixed> Строка.
     *
     * @throws CharacterInvalidException Если значение битое.
     */
    private function merge(string $code, array $rawRows, StateSpec $spec): array
    {
        $first = $rawRows[0];
        $row = $this->identity($code, $first);
        $parameters = $this->parameters($first);
        $value = $this->value($first, $spec);
        foreach (array_slice($rawRows, 1) as $next) {
            $parameters = $this->mergeParameters($parameters, $this->parameters($next));
            $value = $this->mergedValue($value, $this->value($next, $spec), $spec);
        }

        $row['parameters'] = $parameters;
        $row['value'] = $this->clamp($value, $spec);

        return $row;
    }

    /**
     * Строки independent.
     *
     * @param string $code Код.
     * @param array<int, array<string, mixed>> $rawRows Сырые строки.
     * @param StateSpec $spec Карточка.
     *
     * @return array<int, array<string, mixed>> Строки.
     *
     * @throws CharacterInvalidException Если значение битое.
     */
    private function separate(string $code, array $rawRows, StateSpec $spec): array
    {
        $rows = [];
        foreach ($rawRows as $rawRow) {
            $row = $this->identity($code, $rawRow);
            $row['parameters'] = $this->parameters($rawRow);
            $row['value'] = $this->clamp($this->value($rawRow, $spec), $spec);
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * Идентичность и параметры строки.
     *
     * @param string $code Код.
     * @param array<string, mixed> $rawRow Сырая строка.
     *
     * @return array<string, mixed> Строка.
     */
    private function identity(string $code, array $rawRow): array
    {
        $row = ['stateRuleCode' => $code];
        foreach (
            ['id', 'runtimeId', 'sourceRuleCode', 'boundSourceKey', 'boundSustainId', 'maim', 'derived'] as $field
        ) {
            if (array_key_exists($field, $rawRow)) {
                $row[$field] = $rawRow[$field];
            }
        }

        if (($rawRow['runtime'] ?? false) === true) {
            $row['runtime'] = true;
        }

        return $row;
    }

    /**
     * Параметры строки.
     *
     * @param array<string, mixed> $rawRow Сырая строка.
     *
     * @return array<string, mixed> Параметры.
     *
     * @throws CharacterInvalidException Если параметры не map.
     */
    private function parameters(array $rawRow): array
    {
        if (!array_key_exists('parameters', $rawRow)) {
            return [];
        }

        $parameters = $rawRow['parameters'];
        if (!is_array($parameters) || ($parameters !== [] && array_is_list($parameters))) {
            throw new CharacterInvalidException('Character state parameters are invalid');
        }

        return $parameters;
    }

    /**
     * Слияние параметров: входящее поверх лежащего.
     *
     * @param array<string, mixed> $current Лежащие.
     * @param array<string, mixed> $incoming Новые.
     *
     * @return array<string, mixed> Параметры.
     */
    private function mergeParameters(array $current, array $incoming): array
    {
        return array_replace($current, $incoming);
    }

    /**
     * Сырое значение строки.
     *
     * @param array<string, mixed> $rawRow Строка.
     * @param StateSpec $spec Карточка.
     *
     * @return int|array{base: int, size: int} Значение.
     *
     * @throws CharacterInvalidException Если значение не по типу.
     */
    private function value(array $rawRow, StateSpec $spec): int|array
    {
        $type = $spec->getValueType();
        if ($type === 'flag') {
            return 1;
        }

        $value = $rawRow['value'] ?? null;
        if ($type === 'number') {
            if (!is_int($value)) {
                throw new CharacterInvalidException('Character state value is invalid');
            }

            return $value;
        }

        if (is_array($value) && is_int($value['base'] ?? null) && is_int($value['size'] ?? null)) {
            return ['base' => $value['base'], 'size' => $value['size']];
        }

        throw new CharacterInvalidException('Character state value is invalid');
    }

    /**
     * Слияние значений sum/max.
     *
     * @param int|array $current Лежащее.
     * @param int|array $incoming Новое.
     * @param StateSpec $spec Карточка.
     *
     * @return int|array Значение.
     */
    private function mergedValue(int|array $current, int|array $incoming, StateSpec $spec): int|array
    {
        if ($spec->getAggregation() === 'set') {
            return $incoming;
        }

        if (is_int($current) && is_int($incoming)) {
            return $spec->getAggregation() === 'max' ? max($current, $incoming) : $current + $incoming;
        }

        if (!is_array($current) || !is_array($incoming) || $current['size'] !== $incoming['size']) {
            return $incoming;
        }

        if ($spec->getAggregation() === 'max') {
            return $incoming['base'] > $current['base'] ? $incoming : $current;
        }

        return ['base' => $current['base'] + $incoming['base'], 'size' => $current['size']];
    }

    /**
     * Clamp значения.
     *
     * @param int|array $value Значение.
     * @param StateSpec $spec Карточка.
     *
     * @return int|array Значение.
     */
    private function clamp(int|array $value, StateSpec $spec): int|array
    {
        if (is_int($value)) {
            $min = $spec->getValueMin();
            $max = $spec->getValueMax();
            if ($min !== null) {
                $value = max($value, $min);
            }

            if ($max !== null) {
                $value = min($value, $max);
            }
        }

        return $value;
    }

    /**
     * Итог числа.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     * @param StateSpec $spec Карточка.
     *
     * @return int|null Итог или null.
     */
    private function total(array $rows, StateSpec $spec): ?int
    {
        if ($spec->getValueType() !== 'number') {
            return null;
        }

        $aggregation = $spec->getAggregation();
        $total = 0;
        foreach ($rows as $row) {
            $value = $row['value'] ?? 0;
            if (!is_int($value)) {
                continue;
            }

            $total = match ($aggregation) {
                'max' => max($total, $value),
                'set' => $value,
                default => $total + $value,
            };
        }

        return $total;
    }

    /**
     * Сырые источники модификаторов в детерминированном порядке.
     *
     * @param array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> $codes Строки.
     * @param array<string, true> $suppressed Подавленные коды.
     * @param array<int, StateModifierSource> $grants Гранты.
     *
     * @return array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}> Источники.
     */
    private function sources(array $codes, array $suppressed, array $grants): array
    {
        $sources = [];
        foreach ($codes as $code => $entry) {
            if (isset($suppressed[$code])) {
                continue;
            }

            $rawRows = $this->sortedRawRows($entry['rows']);
            $rows = $rawRows === []
                ? []
                : ($entry['spec']->getAggregation() !== 'independent'
                    ? [$this->merge($code, $rawRows, $entry['spec'])]
                    : $this->separate($code, $rawRows, $entry['spec']));
            foreach ($rows as $row) {
                $units = is_int($row['value'] ?? null) ? $row['value'] : 1;
                foreach (StateEffects::active($entry['spec'], $row['parameters'] ?? []) as $effect) {
                    if ($effect instanceof StateModifyEffect) {
                        if ($effect->getModify()->isPerUnit() && $units === 0) {
                            continue;
                        }

                        $sources[] = [
                            'modify' => $effect->getModify(),
                            'source' => $row,
                            'units' => $units,
                            'parameters' => [],
                        ];
                    }
                }
            }
        }

        foreach ($grants as $grant) {
            $sources[] = [
                'modify' => $grant->getModify(),
                'source' => null,
                'units' => $grant->getUnits(),
                'parameters' => $grant->getParameters(),
            ];
        }

        return $sources;
    }

    /**
     * Строки raw в порядке проекции.
     *
     * @param array<int, array<string, mixed>> $rows Строки.
     *
     * @return array<int, array<string, mixed>> Строки.
     */
    private function sortedRawRows(array $rows): array
    {
        usort($rows, $this->rowOrder(...));

        return $rows;
    }

    /**
     * Добавляет цели value/period/damage/decay без реальных строк.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> $codes Коды.
     * @param array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}> $sources Источники.
     *
     * @return array<string, array{spec: StateSpec, runtime: bool, rows: array<int, array<string, mixed>>}> Коды.
     */
    private function withTargets(CharacterRuleSlice $slice, array $codes, array $sources): array
    {
        foreach ($sources as $source) {
            $target = $source['modify']->getTargetStateCode();
            if (isset($codes[$target])) {
                continue;
            }

            $spec = $slice->findLive($target)?->getSpec();
            if ($spec instanceof StateSpec) {
                $codes[$target] = ['spec' => $spec, 'runtime' => false, 'rows' => []];
            }
        }

        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->isSpecBroken() ? null : $rule->getSpec();
            if (!$spec instanceof StateSpec) {
                continue;
            }

            foreach ($spec->getTicks() as $tick) {
                $target = $tick instanceof StateRaiseTick ? $tick->getTargetStateCode() : null;
                if ($target === null || isset($codes[$target])) {
                    continue;
                }

                $targetSpec = $slice->findLive($target)?->getSpec();
                if ($targetSpec instanceof StateSpec) {
                    $codes[$target] = ['spec' => $targetSpec, 'runtime' => false, 'rows' => []];
                }
            }
        }

        ksort($codes);

        return $codes;
    }

    /**
     * Группировка модификаторов по цели и полю.
     *
     * @param array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}> $sources Источники.
     * @param array<string, mixed> $codes Коды состояний.
     *
     * @return array<string, array<string, array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}>>> План.
     */
    private function modifiers(array $sources, array $codes): array
    {
        $plan = [];
        foreach ($sources as $source) {
            $modify = $source['modify'];
            $target = $modify->getTargetStateCode();
            if (!isset($codes[$target])) {
                continue;
            }

            $plan[$target][$modify->getTarget()][] = $source;
        }

        return $plan;
    }

    /**
     * Применяет модификаторы value.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки (по ссылке).
     * @param StateFieldPlan $plan План.
     *
     * @return void
     */
    private function applyValue(array &$rows, StateFieldPlan $plan): void
    {
        foreach ($rows as $code => &$entry) {
            $spec = $entry['spec'];
            if ($spec->getValueType() !== 'number') {
                continue;
            }

            foreach ($entry['rows'] as &$row) {
                $operations = $plan->operationsFor($code, 'value', $this->rowKey($row));
                if ($operations === []) {
                    continue;
                }

                $base = is_int($row['value'] ?? null) ? $row['value'] : 0;
                $row['value'] = $this->modifiers->apply(
                    $operations,
                    $base,
                    $spec->getValueMin(),
                    $spec->getValueMax(),
                );
            }

            unset($row);
            if ($entry['rows'] === [] && $spec->getAggregation() !== 'independent') {
                $operations = $plan->operationsFor($code, 'value', '*');
                if ($operations !== []) {
                    $entry['rows'][] = [
                        'stateRuleCode' => $code,
                        'derived' => true,
                        'parameters' => [],
                        'value' => $this->modifiers->apply(
                            $operations,
                            0,
                            $spec->getValueMin(),
                            $spec->getValueMax(),
                        ),
                    ];
                }
            }

            if (($entry['rows'][0]['suppressed'] ?? false) !== true) {
                $entry['total'] = $this->total($entry['rows'], $spec);
            }
        }

        unset($entry);
    }

    /**
     * Применяет модификаторы period/damage/decay.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки (по ссылке).
     * @param StateFieldPlan $plan План.
     *
     * @return void
     */
    private function applyTicks(array &$rows, StateFieldPlan $plan): void
    {
        foreach ($rows as $code => &$entry) {
            $tick = $this->dotTick($entry['spec']);
            if ($tick === null) {
                continue;
            }

            foreach ($entry['rows'] as &$row) {
                $key = $this->rowKey($row);
                $period = $this->period($row, $tick);
                $periodOps = $plan->operationsFor($code, 'period', $key);
                $row['period'] = $this->modifiers->apply($periodOps, $period, 1, null);
                $this->applyDecay($row, $tick, $plan->operationsFor($code, 'decay', $key));
                $this->applyDamage($row, $tick, $plan->operationsFor($code, 'damage', $key));
            }

            unset($row);
        }

        unset($entry);
    }

    /**
     * Модификаторы damage от state_add.amount — цепочка для тика.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки (по ссылке).
     * @param StateFieldPlan $plan План.
     *
     * @return void
     */
    private function applyDamageChains(array &$rows, StateFieldPlan $plan): void
    {
        foreach ($rows as $entry) {
            foreach ($entry['spec']->getTicks() as $tick) {
                if (!$tick instanceof StateAddTick) {
                    continue;
                }

                $target = $tick->getTargetStateCode();
                if (!isset($rows[$target])) {
                    continue;
                }

                $operations = $plan->damageChain($target);
                if ($operations === []) {
                    continue;
                }

                foreach ($rows[$target]['rows'] as &$row) {
                    $row['damageModifiers'] = $operations;
                }

                unset($row);
            }
        }
    }

    /**
     * Цепочка операций для цели и поля.
     *
     * @param array<int, array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>}> $sources Источники.
     * @param string $code Цель.
     * @param string $field Поле.
     * @param array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>} $target Цель.
     * @param FormulaContext $context Контекст.
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $totals Снимок.
     * @param array<string, mixed>|null $targetRowData Строка independent-цели или null.
     *
     * @return array<int, array{operation: string, value: int, decay?: array<string, mixed>}> Операции.
     *
     * @throws RuleInvalidException Если формула модификатора неверна.
     */
    private function operations(
        array $sources,
        string $code,
        string $field,
        array $target,
        FormulaContext $context,
        array $totals,
        ?array $targetRowData = null,
    ): array {
        if ($sources === []) {
            return [];
        }

        $targetRow = $this->targetRow($code, $target, $targetRowData);
        $operations = [];
        foreach ($sources as $source) {
            $modify = $source['modify'];
            if ($modify->getTarget() !== $field) {
                continue;
            }

            if ($field === 'decay' && $modify->getDecay() !== null) {
                $operations[] = [
                    'operation' => 'set',
                    'value' => 0,
                    'decay' => $this->decayNode($modify->getDecay()),
                ];
                continue;
            }

            $value = $this->operationValue($source, $context, $totals, $targetRow);
            $operations[] = ['operation' => $modify->getOperation(), 'value' => $value];
        }

        return $operations;
    }

    /**
     * Узел decay для `set`.
     *
     * @param StateDecay $decay Затухание.
     *
     * @return array{kind: string, value: int|array{base: int, size: int}} Узел.
     */
    private function decayNode(StateDecay $decay): array
    {
        if ($decay instanceof DimensionalDecay) {
            return [
                'kind' => 'dimensional',
                'value' => [
                    'base' => $decay->getValue()->getBase(),
                    'size' => $decay->getValue()->getSize(),
                ],
            ];
        }

        if ($decay instanceof FixedDecay) {
            return ['kind' => 'fixed', 'value' => $decay->getValue()];
        }

        return ['kind' => 'fixed', 'value' => 0];
    }

    /**
     * Значение операции с per_unit.
     *
     * @param array{modify: StateModify, source: array<string, mixed>|null, units: int, parameters: array<string, int>} $source Источник.
     * @param FormulaContext $context Контекст.
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $totals Снимок.
     * @param StateRow $targetRow Цель.
     *
     * @return int Число.
     *
     * @throws RuleInvalidException Если формулы нет.
     */
    private function operationValue(
        array $source,
        FormulaContext $context,
        array $totals,
        StateRow $targetRow,
    ): int {
        $modify = $source['modify'];
        $formula = $modify->getValue();
        if ($formula === null) {
            throw new RuleInvalidException('state_modify: операция без формулы');
        }

        $snapshot = $this->snapshot($totals);
        $ctx = $context
            ->withStateRows($snapshot['rows'], $snapshot['totals'])
            ->withTargetState($targetRow);
        if ($source['source'] !== null) {
            $ctx = $ctx->withStateRow($this->stateRowOf($source['source']));
        }

        $value = $this->evaluations->evaluateScalar($formula, $ctx);
        if ($modify->isPerUnit()) {
            $value *= $source['units'];
        }

        return $value;
    }

    /**
     * Строка цели для формулы.
     *
     * @param string $code Код.
     * @param array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>} $target Цель.
     * @param array<string, mixed>|null $rowData Строка independent-цели или null.
     *
     * @return StateRow Строка.
     */
    private function targetRow(string $code, array $target, ?array $rowData): StateRow
    {
        $row = $rowData ?? ($target['rows'][0] ?? []);
        $parameters = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
        $value = $target['spec']->getAggregation() !== 'independent'
            ? (is_int($target['total'] ?? null) ? $target['total'] : 0)
            : (is_int($row['value'] ?? null) ? $row['value'] : 0);

        return new StateRow($code, $value, null, $parameters);
    }

    /**
     * Снимок строк и итогов для формул модификаторов.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки.
     *
     * @return array{rows: array<string, array<int, StateRow>>, totals: array<string, int>} Снимок.
     */
    private function snapshot(array $rows): array
    {
        $rowMap = [];
        $totalMap = [];
        foreach ($rows as $code => $entry) {
            foreach ($entry['rows'] as $row) {
                $rowMap[$code][] = $this->stateRowOf($row);
            }

            if (is_int($entry['total'] ?? null)) {
                $totalMap[$code] = $entry['total'];
            }
        }

        return ['rows' => $rowMap, 'totals' => $totalMap];
    }

    /**
     * Строка листа как StateRow.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return StateRow Строка.
     */
    private function stateRowOf(array $row): StateRow
    {
        $code = is_string($row['stateRuleCode'] ?? null) ? $row['stateRuleCode'] : '';
        $value = $row['value'] ?? null;

        return new StateRow(
            $code,
            is_int($value) ? $value : null,
            is_array($value) ? self::dimensional($value) : null,
            is_array($row['parameters'] ?? null) ? $row['parameters'] : [],
        );
    }

    /**
     * Период DOT.
     *
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return int Период.
     */
    private function period(array $row, DamageOverTimeTick $tick): int
    {
        $periodicity = $row['parameters']['periodicity'] ?? null;
        if (is_array($periodicity) && is_int($periodicity['value'] ?? null)) {
            return max(1, $periodicity['value']);
        }

        $fromTick = $tick->getPeriodicity();
        if ($fromTick !== null) {
            return max(1, $fromTick->getValue());
        }

        return 1;
    }

    /**
     * Затухание строки.
     *
     * @param array<string, mixed> $row Строка (по ссылке).
     * @param DamageOverTimeTick $tick Тик.
     * @param array<int, array{operation: string, value: int, decay?: array<string, mixed>}> $operations Цепочка decay.
     *
     * @return void
     */
    private function applyDecay(array &$row, DamageOverTimeTick $tick, array $operations): void
    {
        $replaced = $this->decaySet($operations);
        if ($replaced !== null) {
            $row['decay'] = $replaced;

            return;
        }

        $decay = $this->decayShape($row, $tick);
        if ($decay === null) {
            $decay = ['kind' => 'fixed', 'value' => 0];
        }

        if ($decay['kind'] === 'fixed') {
            $row['decay'] = [
                'kind' => 'fixed',
                'value' => $this->modifiers->apply($operations, (int) $decay['value'], 0, null),
            ];

            return;
        }

        $base = is_array($decay['value']) ? (int) ($decay['value']['base']) : 0;
        $size = is_array($decay['value']) ? (int) ($decay['value']['size']) : 0;
        $row['decay'] = [
            'kind' => 'dimensional',
            'value' => [
                'base' => $this->modifiers->apply($operations, $base, 0, null),
                'size' => $size,
            ],
        ];
    }

    /**
     * Узел decay из операции `set`.
     *
     * @param array<int, array<string, mixed>> $operations Цепочка decay.
     *
     * @return array{kind: string, value: int|array{base: int, size: int}}|null Узел.
     */
    private function decaySet(array $operations): ?array
    {
        $node = null;
        foreach ($operations as $operation) {
            if (($operation['operation'] ?? null) !== 'set' || !is_array($operation['decay'] ?? null)) {
                continue;
            }

            $node = $operation['decay'];
        }

        if ($node === null) {
            return null;
        }

        if (($node['kind'] ?? null) === 'dimensional' && is_array($node['value'] ?? null)) {
            return [
                'kind' => 'dimensional',
                'value' => [
                    'base' => max(0, (int) ($node['value']['base'] ?? 0)),
                    'size' => (int) ($node['value']['size'] ?? 0),
                ],
            ];
        }

        return ['kind' => 'fixed', 'value' => max(0, (int) ($node['value'] ?? 0))];
    }

    /**
     * База затухания строки.
     *
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return array{kind: string, value: int|array{base: int, size: int}}|null Затухание.
     */
    private function decayShape(array $row, DamageOverTimeTick $tick): ?array
    {
        $decay = $row['parameters']['decay'] ?? null;
        if (!is_array($decay)) {
            $decay = $tick->getDecay();
        }

        if ($decay === null) {
            return null;
        }

        if ($decay instanceof FixedDecay) {
            return ['kind' => 'fixed', 'value' => $decay->getValue()];
        }

        if ($decay instanceof DimensionalDecay) {
            return [
                'kind' => 'dimensional',
                'value' => [
                    'base' => $decay->getValue()->getBase(),
                    'size' => $decay->getValue()->getSize(),
                ],
            ];
        }

        if (is_array($decay) && ($decay['kind'] ?? null) === 'fixed' && is_int($decay['value'] ?? null)) {
            return ['kind' => 'fixed', 'value' => $decay['value']];
        }

        if (
            is_array($decay)
            && ($decay['kind'] ?? null) === 'dimensional'
            && is_int($decay['base'] ?? null)
            && is_int($decay['size'] ?? null)
        ) {
            return ['kind' => 'dimensional', 'value' => ['base' => $decay['base'], 'size' => $decay['size']]];
        }

        if (
            is_array($decay)
            && ($decay['kind'] ?? null) === 'dimensional'
            && is_array($decay['value'] ?? null)
            && is_int($decay['value']['base'] ?? null)
            && is_int($decay['value']['size'] ?? null)
        ) {
            return ['kind' => 'dimensional', 'value' => $decay['value']];
        }

        return null;
    }

    /**
     * База и модификаторы урона DOT.
     *
     * @param array<string, mixed> $row Строка (по ссылке).
     * @param DamageOverTimeTick $tick Тик.
     * @param array<int, array{operation: string, value: int, decay?: array<string, mixed>}> $operations Цепочка damage.
     *
     * @return void
     */
    private function applyDamage(array &$row, DamageOverTimeTick $tick, array $operations): void
    {
        $base = $this->damageBase($row, $tick);
        if ($base === null) {
            return;
        }

        if (is_int($base)) {
            $row['damage'] = $this->modifiers->apply($operations, $base, 0, null);

            return;
        }

        $row['damage'] = [
            'base' => $this->modifiers->apply($operations, $base['base'], 0, null),
            'size' => $base['size'],
        ];
    }

    /**
     * База урона DOT.
     *
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return int|array{base: int, size: int}|null База.
     */
    private function damageBase(array $row, DamageOverTimeTick $tick): int|array|null
    {
        if ($tick->getDamageKind() === 'fixed') {
            return $tick->getAmount();
        }

        if ($tick->getDamageKind() === 'value') {
            return $this->numeric($row['value'] ?? null);
        }

        if ($tick->getDamageKind() !== 'parameter') {
            return null;
        }

        $code = $tick->getParameter();
        $value = is_string($code) ? ($row['parameters'][$code] ?? null) : null;

        return $this->numeric($value);
    }

    /**
     * Число из параметра.
     *
     * @param mixed $value Значение.
     *
     * @return int|array{base: int, size: int}|null Число.
     */
    private function numeric(mixed $value): int|array|null
    {
        if (is_int($value)) {
            return $value;
        }

        if ($value instanceof DimensionalNumber) {
            return ['base' => $value->getBase(), 'size' => $value->getSize()];
        }

        if (is_array($value) && is_int($value['base'] ?? null) && is_int($value['size'] ?? null)) {
            return ['base' => $value['base'], 'size' => $value['size']];
        }

        return null;
    }

    /**
     * Тик DOT карточки.
     *
     * @param StateSpec $spec Карточка.
     *
     * @return DamageOverTimeTick|null Тик.
     */
    private function dotTick(StateSpec $spec): ?DamageOverTimeTick
    {
        foreach ($spec->getTicks() as $tick) {
            if ($tick instanceof DamageOverTimeTick) {
                return $tick;
            }
        }

        return null;
    }

    /**
     * Документ stateFields.
     *
     * @param array<string, array{spec: StateSpec, total: int|null, rows: array<int, array<string, mixed>>}> $rows Строки.
     *
     * @return array<string, mixed> Проекция.
     */
    private function document(array $rows): array
    {
        $result = [];
        foreach ($rows as $code => $entry) {
            $rows = [];
            foreach ($entry['rows'] as $row) {
                $parameters = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
                $out = $this->identity($code, $row);
                $value = $row['value'] ?? null;
                if (is_int($value) || is_array($value)) {
                    $out['value'] = $value;
                }

                foreach (['period', 'damage', 'damageModifiers', 'decay'] as $field) {
                    if (array_key_exists($field, $row)) {
                        $out[$field] = $row[$field];
                    }
                }

                if (array_key_exists('duration', $parameters)) {
                    $out['duration'] = $parameters['duration'];
                }

                $out['parameters'] = $parameters;
                if (($row['suppressed'] ?? false) === true) {
                    $out['suppressed'] = true;
                }

                $rows[] = $out;
            }

            $entryOut = ['rows' => $rows];
            if (is_int($entry['total'] ?? null)) {
                $entryOut['total'] = $entry['total'];
            }

            $result[$code] = $entryOut;
        }

        return $result;
    }
}
