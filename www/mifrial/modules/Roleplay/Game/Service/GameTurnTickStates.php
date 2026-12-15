<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassTooLong
// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.ClassComplexityTooHigh
// phpcs:disable MifrialCodingStandard.Metrics.MethodQuality
// Один проход тиков: разбиение на сервисы дробит общий граф и рабочую копию.

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Character\Dto\CharacterChoices;
use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Interface\Service\ICharacterFormulaContexts;
use Mifrial\Roleplay\Character\Service\CharacterSheetFormulaContext;
use Mifrial\Roleplay\Character\Service\Save\CharacterChoiceAssembler;
use Mifrial\Roleplay\Character\Service\Sheet\Spec\CharacterStateModifierGrants;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Character\Service\Sheet\StateFieldModifiers;
use Mifrial\Roleplay\Character\Service\Sheet\StateWorkingCopy;
use Mifrial\Roleplay\Game\Dto\GameRecord;
use Mifrial\Roleplay\Game\Exception\GameInvalidException;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Dto\Spec\DamageTypeSpec;
use Mifrial\Roleplay\Rule\Dto\Spec\State\DamageOverTimeTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\ParameterCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateAddTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateCheckTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRaiseTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateRemoveTick;
use Mifrial\Roleplay\Rule\Dto\Spec\State\StateValueStepTick;
use Mifrial\Roleplay\Rule\Dto\Spec\StateSpec;
use Mifrial\Roleplay\Rule\Dto\StateRow;
use Mifrial\Roleplay\Rule\Interface\Service\IFormulaEvaluations;
use Mifrial\Roleplay\Rule\Service\StateTickGraph;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;
use Throwable;

/**
 * Тики состояний по `StateSpec.ticks`: state-эффекты, проверки и DOT.
 *
 * Работа идёт по рабочей копии листа, результат каждого эффекта виден
 * следующему. Наружу отдаются только операции Character.
 */
final class GameTurnTickStates
{
    /**
     * Создаёт конвейер.
     *
     * @param StateTickGraph $graph Граф порядка.
     * @param StateEffectiveFields $effective Проекция.
     * @param StateFieldModifiers $modifiers Композиция state_modify.
     * @param CharacterStateModifierGrants $grants Пассивные гранты.
     * @param CharacterSheetFormulaContext $contexts Контекст листа.
     * @param IFormulaEvaluations $evaluations Формулы.
     * @param GameCheckRoll $checks Броски.
     * @param GameStrikeSplits $splits Деление урона.
     * @param ICharacterFormulaContexts $formulaContexts Контекст урона.
     * @param GameStrikeConsequences $consequences Последствия урона.
     * @param GameStrikeConsequenceRules $rules Таблицы последствий.
     *
     * @return void
     */
    public function __construct(
        private readonly StateTickGraph $graph,
        private readonly StateEffectiveFields $effective,
        private readonly StateFieldModifiers $modifiers,
        private readonly CharacterStateModifierGrants $grants,
        private readonly CharacterSheetFormulaContext $contexts,
        private readonly IFormulaEvaluations $evaluations,
        private readonly GameCheckRoll $checks,
        private readonly GameStrikeSplits $splits,
        private readonly ICharacterFormulaContexts $formulaContexts,
        private readonly GameStrikeConsequences $consequences,
        private readonly GameStrikeConsequenceRules $rules,
    ) {
    }

    /**
     * State-эффекты: add, raise, step, parameter_check, state_check.
     *
     * @param CharacterRuleSlice $slice Срез листа.
     * @param array<string, mixed> $sheet Лист с проекцией.
     * @param array<string, mixed> $choices Выборы.
     *
     * @return array{
     *     operations: list<array<string, mixed>>,
     *     rolls: list<array<string, mixed>>,
     *     increase: array<string, array{before: int, after: int, check_code: string|null}>,
     *     decrease: array<string, array{before: int, after: int}>,
     *     working: StateWorkingCopy
     * } Итог.
     *
     * @throws GameInvalidException Если карточка или пул битые.
     */
    public function buildState(CharacterRuleSlice $slice, array $sheet, array $choices): array
    {
        $working = $this->working($slice, $sheet, $choices);
        $start = $working->fields();
        $operations = [];
        $rolls = [];
        $increase = [];
        $decrease = [];
        foreach ($this->order($slice) as $code) {
            $spec = $this->spec($slice, $code);
            if ($spec === null || $this->rowsOf($working->fields(), $code) === []) {
                continue;
            }

            foreach ($spec->getTicks() as $tick) {
                if ($tick instanceof StateAddTick) {
                    $this->stateAdd($slice, $working, $code, $tick, $start, $operations, $increase);
                } elseif ($tick instanceof StateRaiseTick) {
                    $this->stateRaise($slice, $working, $code, $tick, $start, $increase);
                } elseif ($tick instanceof StateValueStepTick) {
                    $this->valueStep($working, $code, $tick, $operations);
                } elseif ($tick instanceof ParameterCheckTick) {
                    $this->parameterCheck($slice, $working, $code, $tick, $rolls, $operations);
                } elseif ($tick instanceof StateCheckTick) {
                    $this->stateCheck($slice, $working, $code, $tick, $start, $rolls, $operations);
                }
            }

            foreach ($this->rowsOf($working->fields(), $code) as $row) {
                foreach ($this->codeTicks($spec, $row) as $tick) {
                    $this->stateRemove($working, $code, $row, $tick, $start, $operations, $decrease);
                }
            }
        }

        return [
            'operations' => $operations,
            'rolls' => $rolls,
            'increase' => $increase,
            'decrease' => $decrease,
            'working' => $working,
        ];
    }

    /**
     * Периодический урон после state-эффектов и проверок прироста.
     *
     * @param GameRecord $game Игра.
     * @param CharacterRuleSlice $slice Срез листа.
     * @param StateWorkingCopy $working Рабочая копия.
     *
     * @return array{
     *     operations: list<array<string, mixed>>,
     *     rolls: list<array<string, mixed>>,
     *     damage: list<array<string, mixed>>
     * } Итог.
     *
     * @throws GameInvalidException Если период runtime-строки или урон битые.
     */
    public function buildDots(GameRecord $game, CharacterRuleSlice $slice, StateWorkingCopy $working): array
    {
        $operations = [];
        $damage = [];
        foreach ($this->order($slice) as $code) {
            $spec = $this->spec($slice, $code);
            $tick = $spec === null ? null : $this->dotTick($spec);
            if ($tick === null) {
                continue;
            }

            foreach ($this->rowsOf($working->fields(), $code) as $row) {
                $dots = $this->dotRow($game, $slice, $working, $row, $tick);
                foreach ($dots['operations'] as $operation) {
                    $operations[] = $operation;
                }

                if ($dots['report'] !== null) {
                    $damage[] = $dots['report'];
                }
            }
        }

        return ['operations' => $operations, 'rolls' => [], 'damage' => $damage];
    }

    /**
     * Строки эффективной проекции кода.
     *
     * @param array<string, mixed> $fields Проекция.
     * @param string $code Код.
     *
     * @return list<array<string, mixed>> Строки.
     */
    private function rowsOf(array $fields, string $code): array
    {
        $entry = $fields[$code] ?? null;
        $rows = is_array($entry) ? ($entry['rows'] ?? null) : null;
        if (!is_array($rows)) {
            return [];
        }

        $result = [];
        foreach ($rows as $row) {
            if (!is_array($row) || ($row['derived'] ?? false) === true || ($row['suppressed'] ?? false) === true) {
                continue;
            }

            $result[] = $row;
        }

        return $result;
    }

    /**
     * Итог кода.
     *
     * @param array<string, mixed> $fields Проекция.
     * @param string $code Код.
     *
     * @return int Итог или 0.
     */
    private function totalOf(array $fields, string $code): int
    {
        $entry = $fields[$code] ?? null;
        $total = is_array($entry) ? ($entry['total'] ?? null) : null;
        if (is_int($total)) {
            return $total;
        }

        $total = 0;
        foreach ($this->rowsOf($fields, $code) as $row) {
            $value = $row['value'] ?? 0;
            if (is_int($value)) {
                $total += $value;
            }
        }

        return $total;
    }

    /**
     * Рабочая копия из листа.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $choices Выборы.
     *
     * @return StateWorkingCopy Копия.
     *
     * @throws GameInvalidException Если лист битый.
     */
    private function working(CharacterRuleSlice $slice, array $sheet, array $choices): StateWorkingCopy
    {
        try {
            return new StateWorkingCopy(
                $slice,
                $sheet,
                $this->contexts->raw($sheet),
                $this->grants->collect($slice, $this->choices($choices), $this->levels($sheet)),
                $this->effective,
            );
        } catch (Throwable $exception) {
            throw new GameInvalidException('Game turn state sheet is invalid', $exception);
        }
    }

    /**
     * Выборы листа.
     *
     * @param array<string, mixed> $choices Документ.
     *
     * @return CharacterChoices Выборы.
     */
    private function choices(array $choices): CharacterChoices
    {
        return (new CharacterChoiceAssembler())->assemble(
            is_string($choices['name'] ?? null) ? $choices['name'] : '',
            is_string($choices['raceCode'] ?? null) ? $choices['raceCode'] : '',
            is_array($choices['abilities'] ?? null) ? $choices['abilities'] : [],
            is_array($choices['inventory'] ?? null) ? $choices['inventory'] : [],
            is_array($choices['characteristicPurchases'] ?? null) ? $choices['characteristicPurchases'] : [],
            is_array($choices['customRules'] ?? null) ? $choices['customRules'] : [],
            is_bool($choices['active'] ?? null) ? $choices['active'] : null,
        );
    }

    /**
     * Уровни способностей листа.
     *
     * @param array<string, mixed> $sheet Лист.
     *
     * @return array<string, int> Уровни.
     */
    private function levels(array $sheet): array
    {
        $levels = $sheet['abilityLevels'] ?? [];

        return is_array($levels) ? $levels : [];
    }

    /**
     * Порядок кодов из графа.
     *
     * @param CharacterRuleSlice $slice Срез.
     *
     * @return list<string> Коды.
     */
    private function order(CharacterRuleSlice $slice): array
    {
        $specs = [];
        foreach ($slice->getLiveRules() as $rule) {
            $spec = $rule->isSpecBroken() ? null : $rule->getSpec();
            if ($spec instanceof StateSpec) {
                $specs[$rule->getCode()] = $spec;
            }
        }

        return $this->graph->order($specs);
    }

    /**
     * Карточка живого состояния.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param string $code Код.
     *
     * @return StateSpec|null Карточка.
     */
    private function spec(CharacterRuleSlice $slice, string $code): ?StateSpec
    {
        $rule = $slice->findLive($code);
        $spec = $rule === null || $rule->isSpecBroken() ? null : $rule->getSpec();

        return $spec instanceof StateSpec ? $spec : null;
    }

    /**
     * Контекст формулы для строки.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed>|null $row Строка или null.
     *
     * @return FormulaContext Контекст.
     */
    private function context(StateWorkingCopy $working, ?array $row = null): FormulaContext
    {
        $context = $this->contexts->build($working->sheet());
        if ($row === null) {
            return $context;
        }

        return $context->withStateRow($this->stateRow($row));
    }

    /**
     * Строка проекции для формулы.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return StateRow Строка.
     */
    private function stateRow(array $row): StateRow
    {
        $value = $row['value'] ?? null;

        return new StateRow(
            is_string($row['stateRuleCode'] ?? null) ? $row['stateRuleCode'] : '',
            is_int($value) ? $value : null,
            is_array($value) && is_int($value['base'] ?? null) && is_int($value['size'] ?? null)
                ? new DimensionalNumber($value['base'], $value['size'])
                : null,
            is_array($row['parameters'] ?? null) ? $row['parameters'] : [],
        );
    }

    /**
     * Единица `per_unit`: число, размер или 1 у флага.
     *
     * @param array<string, mixed> $row Строка.
     *
     * @return int Значение.
     */
    private function unit(array $row): int
    {
        return StateEffectiveFields::magnitude($row);
    }

    /**
     * Прибавляет к цели.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param string $code Источник.
     * @param StateAddTick $tick Тик.
     * @param array<string, mixed> $start Итоги начала прохода.
     * @param list<array<string, mixed>> $operations Операции.
     * @param array<string, array{before: int, after: int, check_code: string|null}> $increase Отчёт.
     *
     * @return void
     *
     * @throws GameInvalidException Если цель битая.
     */
    private function stateAdd(
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        string $code,
        StateAddTick $tick,
        array $start,
        array &$operations,
        array &$increase,
    ): void {
        $target = $tick->getTargetStateCode();
        foreach ($this->rowsOf($working->fields(), $code) as $row) {
            if (!$this->exists($working->fields(), $code, $row)) {
                continue;
            }

            $amount = $this->evaluations->evaluateScalar($tick->getAmount(), $this->context($working, $row));
            if ($tick->isPerUnit()) {
                $amount *= $this->unit($row);
            }

            $chain = $working->damageChain($target);
            if ($chain !== []) {
                $amount = $this->modifiers->apply($chain, $amount, 0, null);
            }

            if ($amount <= 0) {
                continue;
            }

            $this->write($working, ['kind' => 'putState', 'stateRuleCode' => $target, 'value' => $amount], $operations);
            $this->reportIncrease($slice, $working, $target, $start, $increase);
        }
    }

    /**
     * Тики выбранных кодов строки источника.
     *
     * @param StateSpec $spec Состояние.
     * @param array<string, mixed> $row Строка.
     *
     * @return array<int, StateRemoveTick> Тики.
     */
    private function codeTicks(StateSpec $spec, array $row): array
    {
        $parameters = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
        $codes = $parameters['codes'] ?? [];
        if (!is_array($codes)) {
            return [];
        }

        $catalog = $spec->getTicksByCode();
        $ticks = [];
        foreach ($codes as $code) {
            if (!is_string($code)) {
                continue;
            }

            foreach ($catalog[$code] ?? [] as $tick) {
                if ($tick instanceof StateRemoveTick) {
                    $ticks[] = $tick;
                }
            }
        }

        return $ticks;
    }

    /**
     * Снимает с цели, не ниже текущего итога.
     *
     * @param StateWorkingCopy $working Копия.
     * @param string $code Источник.
     * @param array<string, mixed> $row Строка источника.
     * @param StateRemoveTick $tick Тик.
     * @param array<string, mixed> $start Итоги начала прохода.
     * @param list<array<string, mixed>> $operations Операции.
     * @param array<string, array{before: int, after: int}> $decrease Отчёт.
     *
     * @return void
     */
    private function stateRemove(
        StateWorkingCopy $working,
        string $code,
        array $row,
        StateRemoveTick $tick,
        array $start,
        array &$operations,
        array &$decrease,
    ): void {
        if (!$this->exists($working->fields(), $code, $row)) {
            return;
        }

        $amount = $this->evaluations->evaluateScalar($tick->getAmount(), $this->context($working, $row));
        if ($tick->isPerUnit()) {
            $amount *= $this->unit($row);
        }

        $target = $tick->getTargetStateCode();
        $available = $this->totalOf($working->fields(), $target);
        if ($amount <= 0 || $available <= 0) {
            return;
        }

        $value = min($amount, $available);
        $this->write(
            $working,
            ['kind' => 'putState', 'stateRuleCode' => $target, 'value' => -$value],
            $operations,
        );
        $decrease[$target] = [
            'before' => $decrease[$target]['before'] ?? $this->totalOf($start, $target),
            'after' => $this->totalOf($working->fields(), $target),
        ];
    }

    /**
     * Поднимает цель до floor((источник − offset) / every).
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param string $code Источник.
     * @param StateRaiseTick $tick Тик.
     * @param array<string, mixed> $start Итоги начала прохода.
     * @param array<string, array{before: int, after: int, check_code: string|null}> $increase Отчёт.
     *
     * @return void
     *
     * @throws GameInvalidException Если источник или цель не number.
     */
    private function stateRaise(
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        string $code,
        StateRaiseTick $tick,
        array $start,
        array &$increase,
    ): void {
        $source = $this->spec($slice, $code);
        $target = $this->spec($slice, $tick->getTargetStateCode());
        if (
            $source === null || $target === null
            || $source->getValueType() !== 'number' || $target->getValueType() !== 'number'
            || $source->getAggregation() === 'independent' || $target->getAggregation() === 'independent'
            || $tick->getEvery() <= 0
        ) {
            throw new GameInvalidException('Game turn state raise is invalid');
        }

        $total = $this->totalOf($working->fields(), $code);
        $next = max(0, intdiv(max(0, $total - $tick->getOffset()), $tick->getEvery()));
        $previous = max(
            0,
            intdiv(
                max(0, $this->totalOf($start, $code) - $tick->getOffset()),
                $tick->getEvery(),
            ),
        );

        // Цель получает производную строку-вклад в проекции `stateFields`
        // (сильнейший источник — кровопотеря). Здесь только отчёт о приросте,
        // чтобы сработала проверка прироста (Воля).
        if ($next <= $previous) {
            return;
        }

        $this->reportIncrease($slice, $working, $tick->getTargetStateCode(), $start, $increase);
    }

    /**
     * Шаг значения или длительности.
     *
     * @param StateWorkingCopy $working Копия.
     * @param string $code Код.
     * @param StateValueStepTick $tick Тик.
     * @param list<array<string, mixed>> $operations Операции.
     *
     * @return void
     *
     * @throws GameInvalidException Если поле или значение битые.
     */
    private function valueStep(
        StateWorkingCopy $working,
        string $code,
        StateValueStepTick $tick,
        array &$operations,
    ): void {
        foreach ($this->rowsOf($working->fields(), $code) as $row) {
            if (!$this->exists($working->fields(), $code, $row)) {
                continue;
            }

            $amount = $this->evaluations->evaluateScalar($tick->getAmount(), $this->context($working, $row));
            $raw = $this->rawRow($working->sheet(), $row);
            if ($raw === null) {
                continue;
            }

            if ($tick->getField() === 'duration') {
                $duration = is_array($raw['parameters'] ?? null) ? ($raw['parameters']['duration'] ?? null) : null;
                if (!is_int($duration)) {
                    continue;
                }

                $next = $duration + $amount;
                if ($next <= 0) {
                    $this->removeRow($working, $row, $operations);
                    continue;
                }

                $this->patchRow($working, $row, ['parameters' => ['duration' => $next]], $operations);
                continue;
            }

            $value = $raw['value'] ?? null;
            if (!is_int($value)) {
                continue;
            }

            $next = $value + $amount;
            if ($tick->isRemoveAtZero() && $next <= 0) {
                $this->removeRow($working, $row, $operations);
                continue;
            }

            $spec = $this->spec($working->slice(), $code);
            if ($spec !== null) {
                $next = $this->clamp($next, $spec);
            }

            $this->patchRow($working, $row, ['value' => $next], $operations);
        }
    }

    /**
     * Проверка целочисленного параметра строки.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param string $code Код.
     * @param ParameterCheckTick $tick Тик.
     * @param list<array<string, mixed>> $rolls Броски.
     * @param list<array<string, mixed>> $operations Операции.
     *
     * @return void
     *
     * @throws GameInvalidException Если пул или параметр битые.
     */
    private function parameterCheck(
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        string $code,
        ParameterCheckTick $tick,
        array &$rolls,
        array &$operations,
    ): void {
        $parameter = $tick->getParameter();
        foreach ($this->rowsOf($working->fields(), $code) as $row) {
            if (!$this->exists($working->fields(), $code, $row)) {
                continue;
            }

            $params = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
            $current = $params[$parameter] ?? null;
            if (!is_int($current)) {
                continue;
            }

            $difficulty = $this->evaluations->evaluateScalar($tick->getDifficulty(), $this->context($working, $row));
            $rolled = $this->checks->throwWithDifficulty(
                $slice->getSpaceId(),
                $slice->getRevision(),
                $tick->getCheckCode(),
                $working->sheet(),
                ['base' => $difficulty, 'size' => 0],
            );
            $rolled['label'] = $slice->findLive($tick->getCheckCode())?->getName() ?? $tick->getCheckCode();
            $rolls[] = ['roll' => $rolled, 'text' => $rolled['label'], 'verdict' => null];
            if ($tick->getOnSuccess() !== 'add_rating' || !$rolled['success'] || $rolled['rating'] <= 0) {
                continue;
            }

            $limit = $tick->getClampMax() === 'value' ? $this->unit($row) : (int) $tick->getClampMax();
            $next = min($limit, $current + $rolled['rating']);
            if ($next <= $current) {
                continue;
            }

            $this->patchRow($working, $row, ['parameters' => [$parameter => $next]], $operations);
        }
    }

    /**
     * Проверка при пороге и запись результата.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param string $code Источник.
     * @param StateCheckTick $tick Тик.
     * @param array<string, mixed> $start Итоги начала прохода.
     * @param list<array<string, mixed>> $rolls Броски.
     * @param list<array<string, mixed>> $operations Операции.
     *
     * @return void
     *
     * @throws GameInvalidException Если проверка или цель битые.
     */
    private function stateCheck(
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        string $code,
        StateCheckTick $tick,
        array $start,
        array &$rolls,
        array &$operations,
    ): void {
        $total = $this->totalOf($working->fields(), $code);
        if ($total < $tick->getAtLeast() || $tick->getStep() <= 0) {
            return;
        }

        if ($tick->getWhen() !== 'always' && $total <= $this->totalOf($start, $code)) {
            return;
        }

        $difficulty = $tick->getDifficulty()->getBase()
            ** intdiv($total - $tick->getAtLeast(), $tick->getStep());
        $rolled = $this->checks->throwWithDifficulty(
            $slice->getSpaceId(),
            $slice->getRevision(),
            $tick->getCheckCode(),
            $working->sheet(),
            ['base' => $difficulty, 'size' => 0],
        );
        $rolled['label'] = $slice->findLive($tick->getCheckCode())?->getName() ?? $tick->getCheckCode();
        $rolls[] = ['roll' => $rolled, 'text' => $rolled['label'], 'verdict' => null];
        $value = $this->checkValue($tick, $rolled);
        if ($value === 0) {
            return;
        }

        $target = $this->spec($slice, $tick->getTargetStateCode());
        if ($target === null) {
            throw new GameInvalidException('Game turn state check target is invalid');
        }

        $operation = ['kind' => 'putState', 'stateRuleCode' => $tick->getTargetStateCode()];
        if ($target->isMaim()) {
            if ($tick->getWrite() !== 'failure') {
                throw new GameInvalidException('Game turn state check maim write is invalid');
            }

            $outcome = $this->rules->maimOutcome(
                $slice,
                $working->sheet(),
                $tick->getTargetStateCode(),
                $rolled,
                $difficulty,
            );
            $value = $outcome['strength'];
            if ($value === 0) {
                return;
            }

            $operation['value'] = $value;
            $operation['maim'] = $outcome['sidecar'];
        } elseif ($target->getValueType() !== 'flag') {
            $operation['value'] = $value;
        } elseif ($tick->getWrite() !== 'success') {
            throw new GameInvalidException('Game turn state check write is invalid');
        }

        $this->write($working, $operation, $operations);
    }

    /**
     * Записываемое значение проверки.
     *
     * @param StateCheckTick $tick Тик.
     * @param array<string, mixed> $rolled Бросок.
     *
     * @return int Значение или 0.
     */
    private function checkValue(StateCheckTick $tick, array $rolled): int
    {
        $rating = is_int($rolled['rating'] ?? null) ? $rolled['rating'] : 0;
        $success = ($rolled['success'] ?? false) === true;

        return match ($tick->getWrite()) {
            'rating' => $rating > 0 ? $rating : 0,
            'success' => $success ? 1 : 0,
            'failure' => $rating < 0 ? -$rating : 0,
            default => 0,
        };
    }

    /**
     * Периодический урон одной строки.
     *
     * @param GameRecord $game Игра.
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return array{operations: list<array<string, mixed>>, report: array<string, mixed>|null} Итог.
     *
     * @throws GameInvalidException Если расписание или урон битые.
     */
    private function dotRow(
        GameRecord $game,
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        array $row,
        DamageOverTimeTick $tick,
    ): array {
        $period = is_int($row['period'] ?? null) ? max(1, $row['period']) : 1;
        $runtime = ($row['runtime'] ?? false) === true;
        if ($runtime && $period > 1) {
            throw new GameInvalidException('Game turn effect period is not supported');
        }

        $operations = [];
        $params = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
        $delay = is_int($params['delay'] ?? null) ? max(0, $params['delay']) : 0;
        if ($delay > 0) {
            $delayLeft = $delay - 1;
            $this->patchRow($working, $row, ['parameters' => ['delay' => $delayLeft]], $operations);
            if ($delayLeft > 0) {
                return ['operations' => $operations, 'report' => null];
            }

            // Задержка истекла: первый тик идёт сразу, интервал начнётся после него.
            $params['period_left'] = 0;
        }

        $left = is_int($params['period_left'] ?? null) ? $params['period_left'] : $period;
        if ($period > 1) {
            $left--;
            if ($left > 0) {
                $this->patchRow($working, $row, ['parameters' => ['period_left' => $left]], $operations);

                return ['operations' => $operations, 'report' => null];
            }
        }

        $report = null;
        $damage = $row['damage'] ?? null;
        if (is_int($damage) || (is_array($damage) && is_int($damage['base'] ?? null))) {
            $base = is_array($damage) ? $damage['base'] : $damage;
            $size = is_array($damage) ? $damage['size'] : 0;
            $damageOperations = is_array($row['damageModifiers'] ?? null) ? $row['damageModifiers'] : [];
            $amount = $this->modifiers->apply($damageOperations, $base, 0, null);
            if ($amount > 0) {
                $damaged = $this->damage($game, $slice, $working, $amount, $size, $row, $tick);
                if ($damaged['operations'] !== []) {
                    $working->append($damaged['operations']);
                    foreach ($damaged['operations'] as $operation) {
                        $operations[] = $operation;
                    }
                }

                $report = $damaged['report'];
            }
        }

        foreach ($this->decay($working, $row, $tick, $period) as $operation) {
            $operations[] = $operation;
        }

        return ['operations' => $operations, 'report' => $report];
    }

    /**
     * Урон через боевой конвейер деления.
     *
     * @param GameRecord $game Игра.
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param int $amount Урон.
     * @param int $size Размер.
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return array{operations: list<array<string, mixed>>, report: array<string, mixed>} Итог.
     *
     * @throws GameInvalidException Если тип урона или стойкость битые.
     */
    private function damage(
        GameRecord $game,
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        int $amount,
        int $size,
        array $row,
        DamageOverTimeTick $tick,
    ): array {
        $injury = new DimensionalNumber($amount, $size);
        $damageTypeCode = $this->damageType($row, $tick);
        $split = $this->splits->operation(
            $slice,
            $this->formulaContexts->build($working->sheet()),
            $injury,
            $damageTypeCode,
            $working->sheet(),
        );
        $effects = $this->consequences->effects(
            $game,
            $working->sheet(),
            $injury,
            0,
            $split,
            $damageTypeCode,
            false,
            null,
            false,
            $slice,
            false,
        );
        $stateCode = is_string($row['stateRuleCode'] ?? null) ? $row['stateRuleCode'] : '';
        $stateRule = $slice->findLive($stateCode);
        $typeRule = $slice->findLive($damageTypeCode);
        $typeSpec = $typeRule?->getSpec();

        return [
            'operations' => $effects['operations'],
            'report' => [
                'label' => $stateRule?->getName() ?? $stateCode,
                'amount' => ['base' => $amount, 'size' => $size],
                'damageTypeCode' => $damageTypeCode,
                'damageTypeGenitive' => $typeSpec instanceof DamageTypeSpec
                    ? $typeSpec->getGenitive()
                    : $damageTypeCode,
                'damageTypeName' => mb_strtolower($typeRule?->getName() ?? $damageTypeCode),
                'split' => $split,
                'consequence' => $effects['consequence'],
            ],
        ];
    }

    /**
     * Тип урона: параметр строки или поле тика.
     *
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     *
     * @return string Тип.
     *
     * @throws GameInvalidException Если тип не задан.
     */
    private function damageType(array $row, DamageOverTimeTick $tick): string
    {
        $parameters = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
        $fromRow = $parameters['damage_type_code'] ?? null;
        if (is_string($fromRow) && $fromRow !== '') {
            return $fromRow;
        }

        $code = $tick->getDamageTypeCode();
        if (is_string($code) && $code !== '') {
            return $code;
        }

        throw new GameInvalidException('Game turn damage type is invalid');
    }

    /**
     * Затухание после урона.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param DamageOverTimeTick $tick Тик.
     * @param int $period Период.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function decay(
        StateWorkingCopy $working,
        array $row,
        DamageOverTimeTick $tick,
        int $period,
    ): array {
        $raw = $this->rawRow($working->sheet(), $row);
        if ($raw === null || $tick->getDamageKind() === 'fixed') {
            return $period > 1 ? $this->periodReset($working, $row, $period) : [];
        }

        $decay = is_array($row['decay'] ?? null) ? $row['decay'] : null;
        if ($decay === null) {
            return $period > 1 ? $this->periodReset($working, $row, $period) : [];
        }

        $step = $this->decayStep($decay);
        if ($step === null || $step->getBase() <= 0) {
            return $period > 1 ? $this->periodReset($working, $row, $period) : [];
        }

        if ($tick->getDamageKind() === 'parameter') {
            return $this->decayParameter($working, $row, $raw, $tick, $step, $period);
        }

        return $this->decayValue($working, $row, $raw, $step, $period);
    }

    /**
     * Шаг затухания как размерное число.
     *
     * @param array<string, mixed> $decay Узел decay.
     *
     * @return DimensionalNumber|null Шаг или null.
     */
    private function decayStep(array $decay): ?DimensionalNumber
    {
        if (($decay['kind'] ?? null) === 'fixed' && is_int($decay['value'] ?? null)) {
            return new DimensionalNumber((int) $decay['value'], 0);
        }

        if (($decay['kind'] ?? null) !== 'dimensional') {
            return null;
        }

        // Проекция хранит вложенный value; канонический узел кладёт base/size рядом.
        $pair = is_array($decay['value'] ?? null) ? $decay['value'] : $decay;
        if (!is_int($pair['base'] ?? null) || !is_int($pair['size'] ?? null)) {
            return null;
        }

        return new DimensionalNumber((int) $pair['base'], (int) $pair['size']);
    }

    /**
     * Затухание value.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param array<string, mixed> $raw Сырая строка.
     * @param DimensionalNumber $step Шаг.
     * @param int $period Период.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function decayValue(
        StateWorkingCopy $working,
        array $row,
        array $raw,
        DimensionalNumber $step,
        int $period,
    ): array {
        $value = $raw['value'] ?? null;
        $operations = [];
        if (is_int($value)) {
            $next = $value - $step->toInteger();
            if ($next <= 0) {
                $this->removeRow($working, $row, $operations);

                return $operations;
            }

            $change = ['value' => $next];
            if ($period > 1) {
                $change['parameters'] = ['period_left' => $period];
            }

            $this->patchRow($working, $row, $change, $operations);

            return $operations;
        }

        if (!is_array($value) || !is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
            return [];
        }

        $next = (new DimensionalNumber((int) $value['base'], (int) $value['size']))->subtract($step);
        if ($next->getBase() <= 0) {
            $this->removeRow($working, $row, $operations);

            return $operations;
        }

        $change = ['value' => ['base' => $next->getBase(), 'size' => $next->getSize()]];
        if ($period > 1) {
            $change['parameters'] = ['period_left' => $period];
        }

        $this->patchRow($working, $row, $change, $operations);

        return $operations;
    }

    /**
     * Затухание параметра урона.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param array<string, mixed> $raw Сырая строка.
     * @param DamageOverTimeTick $tick Тик.
     * @param DimensionalNumber $step Шаг.
     * @param int $period Период.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function decayParameter(
        StateWorkingCopy $working,
        array $row,
        array $raw,
        DamageOverTimeTick $tick,
        DimensionalNumber $step,
        int $period,
    ): array {
        $parameter = $tick->getParameter();
        $params = is_array($raw['parameters'] ?? null) ? $raw['parameters'] : [];
        $value = is_string($parameter) ? ($params[$parameter] ?? null) : null;
        $operations = [];
        if (is_int($value)) {
            $next = $value - $step->toInteger();
            if ($next <= 0) {
                $this->removeRow($working, $row, $operations);

                return $operations;
            }

            $this->patchRow(
                $working,
                $row,
                ['parameters' => [$parameter => $next, 'period_left' => $period]],
                $operations,
            );

            return $operations;
        }

        if (
            !is_string($parameter)
            || !is_array($value)
            || !is_int($value['base'] ?? null)
            || !is_int($value['size'] ?? null)
        ) {
            return [];
        }

        $next = (new DimensionalNumber((int) $value['base'], (int) $value['size']))->subtract($step);
        if ($next->getBase() <= 0) {
            $this->removeRow($working, $row, $operations);

            return $operations;
        }

        $this->patchRow(
            $working,
            $row,
            [
                'parameters' => [
                    $parameter => ['base' => $next->getBase(), 'size' => $next->getSize()],
                    'period_left' => $period,
                ],
            ],
            $operations,
        );

        return $operations;
    }

    /**
     * Сброс счётчика периода после урона.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param int $period Период.
     *
     * @return list<array<string, mixed>> Операции.
     */
    private function periodReset(StateWorkingCopy $working, array $row, int $period): array
    {
        $operations = [];
        $this->patchRow($working, $row, ['parameters' => ['period_left' => $period]], $operations);

        return $operations;
    }

    /**
     * Строка ещё в копии.
     *
     * @param array<string, mixed> $fields Проекция.
     * @param string $code Код.
     * @param array<string, mixed> $row Строка.
     *
     * @return bool Значение.
     */
    private function exists(array $fields, string $code, array $row): bool
    {
        $key = $this->rowKey($row);
        foreach ($this->rowsOf($fields, $code) as $candidate) {
            if ($this->rowKey($candidate) === $key) {
                return true;
            }
        }

        return false;
    }

    /**
     * Идентичность строки.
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

        return is_string($runtimeId) ? 'runtime:' . $runtimeId : '*';
    }

    /**
     * Сырая строка листа по идентичности.
     *
     * @param array<string, mixed> $sheet Лист.
     * @param array<string, mixed> $row Эффективная строка.
     *
     * @return array<string, mixed>|null Строка.
     */
    private function rawRow(array $sheet, array $row): ?array
    {
        $states = $sheet['states'] ?? null;
        if (!is_array($states)) {
            return null;
        }

        $key = $this->rowKey($row);
        foreach ($states as $candidate) {
            if (is_array($candidate) && $this->rowKey($candidate) === $key) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Пишет операцию в копию и список.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $operation Операция.
     * @param list<array<string, mixed>> $operations Список.
     *
     * @return void
     */
    private function write(StateWorkingCopy $working, array $operation, array &$operations): void
    {
        $working->append([$operation]);
        $operations[] = $operation;
    }

    /**
     * Патч строки: stored — операция, runtime — только копия.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param array<string, mixed> $change Поля.
     * @param list<array<string, mixed>> $operations Операции.
     *
     * @return void
     */
    private function patchRow(StateWorkingCopy $working, array $row, array $change, array &$operations): void
    {
        $id = $row['id'] ?? null;
        if (is_int($id)) {
            $operation = ['kind' => 'patchState', 'id' => $id, ...$change];
            $working->append([$operation]);
            $operations[] = $operation;

            return;
        }

        $runtimeId = $row['runtimeId'] ?? null;
        if (is_string($runtimeId)) {
            $working->patchRuntime(
                $runtimeId,
                is_array($change['parameters'] ?? null) ? $change['parameters'] : [],
                is_int($change['value'] ?? null) ? $change['value'] : null,
            );
        }
    }

    /**
     * Снятие строки: stored — операция, runtime — только копия.
     *
     * @param StateWorkingCopy $working Копия.
     * @param array<string, mixed> $row Строка.
     * @param list<array<string, mixed>> $operations Операции.
     *
     * @return void
     */
    private function removeRow(StateWorkingCopy $working, array $row, array &$operations): void
    {
        $id = $row['id'] ?? null;
        if (is_int($id)) {
            $operation = ['kind' => 'removeState', 'id' => $id];
            $working->append([$operation]);
            $operations[] = $operation;

            return;
        }

        $runtimeId = $row['runtimeId'] ?? null;
        if (is_string($runtimeId)) {
            $working->patchRuntime($runtimeId, [], null, true);
        }
    }

    /**
     * Дописывает прирост в отчёт.
     *
     * @param CharacterRuleSlice $slice Срез.
     * @param StateWorkingCopy $working Копия.
     * @param string $code Код.
     * @param array<string, mixed> $start Итоги начала.
     * @param array<string, array{before: int, after: int, check_code: string|null}> $increase Отчёт.
     *
     * @return void
     */
    private function reportIncrease(
        CharacterRuleSlice $slice,
        StateWorkingCopy $working,
        string $code,
        array $start,
        array &$increase,
    ): void {
        $spec = $this->spec($slice, $code);
        $increase[$code] = [
            'before' => $increase[$code]['before'] ?? $this->totalOf($start, $code),
            'after' => $this->totalOf($working->fields(), $code),
            'check_code' => $spec?->getIncreaseCheckCode(),
        ];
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
     * Clamp числа карточки.
     *
     * @param int $value Значение.
     * @param StateSpec $spec Карточка.
     *
     * @return int Значение.
     */
    private function clamp(int $value, StateSpec $spec): int
    {
        if ($spec->getValueMin() !== null) {
            $value = max($value, $spec->getValueMin());
        }

        if ($spec->getValueMax() !== null) {
            $value = min($value, $spec->getValueMax());
        }

        return $value;
    }
}
