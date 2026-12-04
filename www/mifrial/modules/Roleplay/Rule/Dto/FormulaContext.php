<?php

declare(strict_types=1);

// phpcs:disable MifrialCodingStandard.Metrics.ClassQuality.TooManyPublicMethods
// Геттеры контекста формулы, не порты DI.

namespace Mifrial\Roleplay\Rule\Dto;

use Mifrial\Roleplay\Rule\Exception\RuleInvalidException;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Узкий контекст обхода формулы. Лист персонажа сюда не входит.
 */
final class FormulaContext
{
    /**
     * Создаёт контекст из значений, которые передал вызывающий.
     *
     * @param array<string, DimensionalNumber> $characteristics Характеристики.
     * @param array<string, int> $abilityLevels Уровни способностей.
     * @param array<string, int> $parameters Параметры.
     * @param array<string, array<string, DimensionalNumber>> $actionCharacteristics Базы характеристик действий.
     * @param int $actionCharacteristicModifier Сдвиг характеристики действия.
     * @param array<string, array<int, StateRow>> $stateRows Строки состояний по коду.
     * @param array<string, int> $stateTotals Итоги состояний по коду.
     * @param StateRow|null $stateRow Текущая строка источника.
     * @param StateRow|null $targetState Цель модификатора состояния.
     * @param int $itemMana Мана оцениваемого предмета.
     * @param DimensionalNumber|null $currentMovementStep Шаг персонажа или null.
     * @param DimensionalNumber|null $height Рост персонажа или null.
     *
     * @return void
     */
    public function __construct(
        private readonly array $characteristics = [],
        private readonly array $abilityLevels = [],
        private readonly array $parameters = [],
        private readonly array $actionCharacteristics = [],
        private readonly int $actionCharacteristicModifier = 0,
        private readonly array $stateRows = [],
        private readonly array $stateTotals = [],
        private readonly ?StateRow $stateRow = null,
        private readonly ?StateRow $targetState = null,
        private readonly int $itemMana = 0,
        private readonly ?DimensionalNumber $currentMovementStep = null,
        private readonly ?DimensionalNumber $height = null,
    ) {
    }

    /**
     * Значение характеристики.
     *
     * @param string $code Код.
     *
     * @return DimensionalNumber|null Пара или null.
     */
    public function findCharacteristic(string $code): ?DimensionalNumber
    {
        return $this->characteristics[$code] ?? null;
    }

    /**
     * Уровень способности. Нет ключа — ноль.
     *
     * @param string $code Код.
     *
     * @return int Уровень.
     */
    public function findAbilityLevel(string $code): int
    {
        return $this->abilityLevels[$code] ?? 0;
    }

    /**
     * Параметр. Нет ключа — null, это не ноль.
     *
     * @param string $code Код.
     *
     * @return int|null Значение или null.
     */
    public function findParameter(string $code): ?int
    {
        return $this->parameters[$code] ?? null;
    }

    /**
     * Параметры контекста способности.
     *
     * @return array<string, int> Значение.
     */
    public function getParameters(): array
    {
        return $this->parameters;
    }

    /**
     * Параметр задан и не null.
     *
     * @param string $code Код.
     *
     * @return bool Значение.
     */
    public function hasParameter(string $code): bool
    {
        return array_key_exists($code, $this->parameters);
    }

    /**
     * База характеристики действия.
     *
     * @param string $action Действие.
     * @param string $code Код характеристики.
     *
     * @return DimensionalNumber|null Пара или null.
     */
    public function findActionCharacteristic(string $action, string $code): ?DimensionalNumber
    {
        return $this->actionCharacteristics[$action][$code] ?? null;
    }

    /**
     * Поле строки состояния.
     *
     * `field` — `value` или `parameters.<code>`. Без кода — текущая строка
     * источника; явный код читает строку effective-проекции. Несколько строк
     * у `independent` — ошибка: для агрегата есть `state_total`.
     *
     * @param string $field Поле.
     * @param string|null $code Код состояния или null — текущая строка.
     *
     * @return mixed Значение или null, если поля нет.
     *
     * @throws RuleInvalidException Если строки нет или строк несколько.
     */
    public function findStateField(string $field, ?string $code = null): mixed
    {
        if ($code === null) {
            if ($this->stateRow === null) {
                throw new RuleInvalidException('state_field без state_code вне контекста строки состояния');
            }

            return $this->fieldOf($this->stateRow, $field);
        }

        return $this->fieldOf($this->singleRow($code), $field);
    }

    /**
     * Поле цели `state_modify`.
     *
     * @param string $field Поле.
     *
     * @return mixed Значение или null, если поля нет.
     *
     * @throws RuleInvalidException Если контекста цели нет.
     */
    public function findTargetField(string $field): mixed
    {
        if ($this->targetState === null) {
            throw new RuleInvalidException('target_field вне контекста state_modify');
        }

        return $this->fieldOf($this->targetState, $field);
    }

    /**
     * Значение строки состояния.
     *
     * @param string $code Код.
     *
     * @return int Значение; нет строк — 0.
     *
     * @throws RuleInvalidException Если строк несколько.
     */
    public function findStateValue(string $code): int
    {
        $row = $this->singleRow($code);

        return $row === null ? 0 : $row->toScalar();
    }

    /**
     * Итог состояния. Нет кода — 0.
     *
     * @param string $code Код.
     *
     * @return int Значение.
     */
    public function findStateTotal(string $code): int
    {
        return $this->stateTotals[$code] ?? 0;
    }

    /**
     * Есть stored/runtime-строка кода. Производная не считается присутствием.
     *
     * @param string $code Код.
     *
     * @return bool Значение.
     */
    public function isStatePresent(string $code): bool
    {
        foreach ($this->stateRows[$code] ?? [] as $row) {
            if (!$row->isDerived()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Строки состояний по коду.
     *
     * @return array<string, array<int, StateRow>> Значение.
     */
    public function getStateRows(): array
    {
        return $this->stateRows;
    }

    /**
     * Итоги состояний по коду.
     *
     * @return array<string, int> Значение.
     */
    public function getStateTotals(): array
    {
        return $this->stateTotals;
    }

    /**
     * Текущая строка источника.
     *
     * @return StateRow|null Значение.
     */
    public function getStateRow(): ?StateRow
    {
        return $this->stateRow;
    }

    /**
     * Цель модификатора состояния.
     *
     * @return StateRow|null Значение.
     */
    public function getTargetState(): ?StateRow
    {
        return $this->targetState;
    }

    /**
     * Дописывает характеристики, не затирая уже заданные закупкой.
     *
     * @param array<string, DimensionalNumber> $defaults Автоматические значения.
     *
     * @return self Контекст.
     */
    public function mergeCharacteristics(array $defaults): self
    {
        return $this->copy(['characteristics' => $this->characteristics + $defaults]);
    }

    /**
     * Копия контекста с заменённой характеристикой.
     *
     * @param string $code Код характеристики.
     * @param DimensionalNumber $value Значение.
     *
     * @return self Контекст.
     */
    public function withCharacteristic(string $code, DimensionalNumber $value): self
    {
        $characteristics = $this->characteristics;
        $characteristics[$code] = $value;

        return $this->copy(['characteristics' => $characteristics]);
    }

    /**
     * Копия контекста с базой характеристики действия.
     *
     * @param string $action Действие.
     * @param string $code Код характеристики.
     * @param DimensionalNumber $value База.
     *
     * @return self Контекст.
     */
    public function withActionCharacteristic(string $action, string $code, DimensionalNumber $value): self
    {
        $actionCharacteristics = $this->actionCharacteristics;
        $actionCharacteristics[$action][$code] = $value;

        return $this->copy(['actionCharacteristics' => $actionCharacteristics]);
    }

    /**
     * Копия контекста с базами характеристик действий. Базы аргумента важнее
     * уже заданных.
     *
     * @param array<string, array<string, DimensionalNumber>> $actionCharacteristics Базы.
     *
     * @return self Контекст.
     */
    public function withActionCharacteristics(array $actionCharacteristics): self
    {
        $merged = $this->actionCharacteristics;
        foreach ($actionCharacteristics as $action => $values) {
            $merged[$action] = $values + ($merged[$action] ?? []);
        }

        return $this->copy(['actionCharacteristics' => $merged]);
    }

    /**
     * Сдвиг характеристики действия в этом контексте.
     *
     * @return int Пункты.
     */
    public function getActionCharacteristicModifier(): int
    {
        return $this->actionCharacteristicModifier;
    }

    /**
     * Копия контекста со сдвигом характеристики действия.
     *
     * @param int $delta Пункты.
     *
     * @return self Контекст.
     */
    public function withActionCharacteristicModifier(int $delta): self
    {
        return $this->copy(['actionCharacteristicModifier' => $delta]);
    }

    /**
     * Копия контекста со строками и итогами состояний.
     *
     * @param array<string, array<int, StateRow>> $stateRows Строки по коду.
     * @param array<string, int> $stateTotals Итоги по коду.
     *
     * @return self Контекст.
     */
    public function withStateRows(array $stateRows, array $stateTotals): self
    {
        return $this->copy(['stateRows' => $stateRows, 'stateTotals' => $stateTotals]);
    }

    /**
     * Копия контекста с текущей строкой источника.
     *
     * @param StateRow|null $row Строка.
     *
     * @return self Контекст.
     */
    public function withStateRow(?StateRow $row): self
    {
        return $this->copy(['stateRow' => $row]);
    }

    /**
     * Копия контекста с целью модификатора состояния.
     *
     * @param StateRow|null $row Цель.
     *
     * @return self Контекст.
     */
    public function withTargetState(?StateRow $row): self
    {
        return $this->copy(['targetState' => $row]);
    }

    /**
     * Копия контекста с маной оцениваемого предмета.
     *
     * @param int $mana Мана.
     *
     * @return self Контекст.
     */
    public function withItemMana(int $mana): self
    {
        return $this->copy(['itemMana' => max(0, $mana)]);
    }

    /**
     * Мана оцениваемого предмета.
     *
     * @return int Значение.
     */
    public function getItemMana(): int
    {
        return $this->itemMana;
    }

    /**
     * Шаг персонажа для `current_movement_step`.
     *
     * @return DimensionalNumber|null Пара или null.
     */
    public function getCurrentMovementStep(): ?DimensionalNumber
    {
        return $this->currentMovementStep;
    }

    /**
     * Копия контекста с шагом персонажа.
     *
     * @param DimensionalNumber $step Шаг.
     *
     * @return self Контекст.
     */
    public function withCurrentMovementStep(DimensionalNumber $step): self
    {
        return $this->copy(['currentMovementStep' => $step]);
    }

    /**
     * Рост персонажа для `height`.
     *
     * @return DimensionalNumber|null Пара или null.
     */
    public function getHeight(): ?DimensionalNumber
    {
        return $this->height;
    }

    /**
     * Копия контекста с ростом персонажа.
     *
     * @param DimensionalNumber $height Рост.
     *
     * @return self Контекст.
     */
    public function withHeight(DimensionalNumber $height): self
    {
        return $this->copy(['height' => $height]);
    }

    /**
     * Копия контекста с заменёнными полями.
     *
     * Единственное место пересборки: новое поле контекста правится здесь, а не
     * в каждом `with*`.
     *
     * @param array{
     *     characteristics?: array<string, DimensionalNumber>,
     *     abilityLevels?: array<string, int>,
     *     parameters?: array<string, int>,
     *     actionCharacteristics?: array<string, array<string, DimensionalNumber>>,
     *     actionCharacteristicModifier?: int,
     *     stateRows?: array<string, array<int, StateRow>>,
     *     stateTotals?: array<string, int>,
     *     stateRow?: StateRow|null,
     *     targetState?: StateRow|null,
     *     itemMana?: int,
     *     currentMovementStep?: DimensionalNumber|null,
     *     height?: DimensionalNumber|null
     * } $overrides Заменяемые поля.
     *
     * @return self Контекст.
     */
    private function copy(array $overrides): self
    {
        $fields = [
            'characteristics' => $this->characteristics,
            'abilityLevels' => $this->abilityLevels,
            'parameters' => $this->parameters,
            'actionCharacteristics' => $this->actionCharacteristics,
            'actionCharacteristicModifier' => $this->actionCharacteristicModifier,
            'stateRows' => $this->stateRows,
            'stateTotals' => $this->stateTotals,
            'stateRow' => $this->stateRow,
            'targetState' => $this->targetState,
            'itemMana' => $this->itemMana,
            'currentMovementStep' => $this->currentMovementStep,
            'height' => $this->height,
        ];

        return new self(...($overrides + $fields));
    }

    /**
     * Одна строка кода или null. Несколько строк — ошибка independent-цели.
     *
     * @param string $code Код.
     *
     * @return StateRow|null Строка или null.
     *
     * @throws RuleInvalidException Если строк несколько.
     */
    private function singleRow(string $code): ?StateRow
    {
        $rows = $this->stateRows[$code] ?? [];
        if (count($rows) > 1) {
            throw new RuleInvalidException('state_field не адресует independent-состояние «' . $code . '»');
        }

        return $rows[0] ?? null;
    }

    /**
     * Поле строки.
     *
     * @param StateRow|null $row Строка или null.
     * @param string $field Поле.
     *
     * @return mixed Значение или null.
     *
     * @throws RuleInvalidException Если поля нет.
     */
    private function fieldOf(?StateRow $row, string $field): mixed
    {
        if ($field === 'value') {
            return $row === null ? 0 : $row->toScalar();
        }

        $prefix = 'parameters.';
        if (str_starts_with($field, $prefix)) {
            return $row?->findParameter(substr($field, strlen($prefix)));
        }

        throw new RuleInvalidException('state_field: поле «' . $field . '» недопустимо');
    }
}
