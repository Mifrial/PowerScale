<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service\Sheet;

use Mifrial\Roleplay\Character\Dto\CharacterRuleSlice;
use Mifrial\Roleplay\Character\Dto\StateFieldPlan;
use Mifrial\Roleplay\Character\Dto\StateModifierSource;
use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\CharacterActualStateRows;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;

/**
 * Рабочая копия листа на один тиковый проход.
 *
 * Строки меняются через `CharacterActualStateRows`, после каждой операции
 * `stateFields` пересобирается по зафиксированному плану `state_modify`:
 * формулы модификаторов не вычисляются повторно, базы и totals — да.
 * Runtime-строки читаются и дают внешние эффекты, но self-записи по ним
 * живут только в копии.
 */
final class StateWorkingCopy
{
    private readonly CharacterActualStateRows $rows;

    /**
     * Текущий лист с `stateFields`.
     *
     * @var array<string, mixed>
     */
    private array $sheet;

    /**
     * План `state_modify` первого прохода.
     */
    private readonly StateFieldPlan $plan;

    /**
     * Создаёт копию.
     *
     * @param CharacterRuleSlice $slice Срез ревизии.
     * @param array<string, mixed> $sheet Лист.
     * @param FormulaContext $context Контекст характеристик и параметров.
     * @param array<int, StateModifierSource> $grants Пассивные гранты.
     * @param StateEffectiveFields $effective Расчёт проекции.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если лист или формула битые.
     */
    public function __construct(
        private readonly CharacterRuleSlice $slice,
        array $sheet,
        FormulaContext $context,
        array $grants,
        private readonly StateEffectiveFields $effective,
    ) {
        $this->rows = new CharacterActualStateRows();
        $captured = $effective->capture($slice, $sheet, $context, $grants);
        $sheet['stateFields'] = $captured['fields'];
        $this->sheet = $sheet;
        $this->plan = $captured['plan'];
    }

    /**
     * Лист рабочей копии.
     *
     * @return array<string, mixed> Лист.
     */
    public function sheet(): array
    {
        return $this->sheet;
    }

    /**
     * Срез ревизии копии.
     *
     * @return CharacterRuleSlice Значение.
     */
    public function slice(): CharacterRuleSlice
    {
        return $this->slice;
    }

    /**
     * Эффективная проекция копии.
     *
     * @return array<string, mixed> stateFields.
     */
    public function fields(): array
    {
        return is_array($this->sheet['stateFields'] ?? null) ? $this->sheet['stateFields'] : [];
    }

    /**
     * Цепочка damage цели `state_add`.
     *
     * Сначала строка текущей проекции, затем зафиксированный план: цель может
     * ещё не иметь строки, но `state_modify` уже добавил её код в план.
     *
     * @param string $code Код цели.
     *
     * @return array<int, array{operation: string, value: int, decay?: array<string, mixed>}> Операции.
     */
    public function damageChain(string $code): array
    {
        foreach ($this->fields()[$code]['rows'] ?? [] as $row) {
            $chain = is_array($row) ? ($row['damageModifiers'] ?? null) : null;
            if (is_array($chain) && $chain !== []) {
                return $chain;
            }
        }

        return $this->plan->damageChain($code);
    }

    /**
     * Применяет операции Character и обновляет проекцию.
     *
     * @param list<array<string, mixed>> $operations Операции.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если операция отвергнута.
     */
    public function append(array $operations): void
    {
        if ($operations === []) {
            return;
        }

        $this->sheet = $this->rows->append($this->sheet, $operations, $this->slice);
        $this->reapply();
    }

    /**
     * Меняет параметры runtime-строки только в копии.
     *
     * @param string $runtimeId Идентичность строки.
     * @param array<string, mixed> $parameters Параметры поверх лежащих.
     * @param int|null $value Новое значение или null.
     * @param bool $remove Снять строку.
     *
     * @return void
     */
    public function patchRuntime(
        string $runtimeId,
        array $parameters = [],
        ?int $value = null,
        bool $remove = false,
    ): void {
        $states = $this->sheet['states'] ?? null;
        if (!is_array($states)) {
            return;
        }

        $next = [];
        foreach ($states as $row) {
            if (!is_array($row) || ($row['runtimeId'] ?? null) !== $runtimeId) {
                $next[] = $row;
                continue;
            }

            if ($remove) {
                continue;
            }

            $current = is_array($row['parameters'] ?? null) ? $row['parameters'] : [];
            $row['parameters'] = array_replace($current, $parameters);
            if ($value !== null) {
                $row['value'] = $value;
            }

            $next[] = $row;
        }

        $this->sheet['states'] = $next;
        $this->reapply();
    }

    /**
     * Пересобирает проекцию по зафиксированному плану.
     *
     * @return void
     *
     * @throws CharacterInvalidException Если строки битые.
     */
    private function reapply(): void
    {
        $this->sheet['stateFields'] = $this->effective->reapply($this->slice, $this->sheet, $this->plan);
    }
}
