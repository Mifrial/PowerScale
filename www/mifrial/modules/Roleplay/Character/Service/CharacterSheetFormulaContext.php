<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Character\Service;

use Mifrial\Roleplay\Character\Exception\CharacterInvalidException;
use Mifrial\Roleplay\Character\Service\Sheet\StateEffectiveFields;
use Mifrial\Roleplay\Rule\Dto\FormulaContext;
use Mifrial\Roleplay\Rule\Value\CharacteristicNumber;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * FormulaContext из уже посчитанного документа sheet.
 */
final class CharacterSheetFormulaContext
{
    /**
     * Собирает контекст из документа sheet.
     *
     * @param array<string, mixed> $sheet Снимок листа.
     * @param array<string, int> $parameters Параметры формул.
     *
     * @return FormulaContext Контекст без баз действий.
     *
     * @throws CharacterInvalidException Если документ битый.
     */
    public function build(array $sheet, array $parameters = []): FormulaContext
    {
        $fields = $this->stateFields($sheet);

        return new FormulaContext(
            characteristics: $this->characteristics($sheet),
            abilityLevels: $this->abilityLevels($sheet),
            parameters: $parameters,
            stateRows: StateEffectiveFields::formulaRows($fields),
            stateTotals: StateEffectiveFields::formulaTotals($fields),
        );
    }

    /**
     * Контекст из возможно неполного листа: null, пока характеристик или
     * уровней способностей в документе нет.
     *
     * Нужен путям, где лист ещё собирается: пустой контекст там дал бы ноль
     * вместо ожидаемого значения и скрыл бы порядок расчёта.
     *
     * @param array<string, mixed> $sheet Снимок листа.
     * @param array<string, int> $parameters Параметры формул.
     *
     * @return FormulaContext|null Контекст или null.
     */
    public function optional(array $sheet, array $parameters = []): ?FormulaContext
    {
        if (!is_array($sheet['abilityLevels'] ?? null)) {
            return null;
        }

        if (!array_key_exists('characteristics', $sheet) && !is_array($sheet['characteristicPurchases'] ?? null)) {
            return null;
        }

        try {
            return $this->build($sheet, $parameters);
        } catch (CharacterInvalidException) {
            return null;
        }
    }

    /**
     * Контекст без строк состояний: характеристики и уровни листа.
     *
     * @param array<string, mixed> $sheet Снимок листа.
     * @param array<string, int> $parameters Параметры формул.
     *
     * @return FormulaContext Контекст.
     *
     * @throws CharacterInvalidException Если документ битый.
     */
    public function raw(array $sheet, array $parameters = []): FormulaContext
    {
        return new FormulaContext(
            characteristics: $this->characteristics($sheet),
            abilityLevels: $this->abilityLevels($sheet),
            parameters: $parameters,
        );
    }

    /**
     * Проекция состояний листа.
     *
     * @param array<string, mixed> $sheet Снимок.
     *
     * @return array<string, mixed> stateFields.
     *
     * @throws CharacterInvalidException Если проекция битая.
     */
    private function stateFields(array $sheet): array
    {
        $fields = $sheet['stateFields'] ?? [];
        if (!is_array($fields)) {
            throw new CharacterInvalidException('Character state fields are invalid');
        }

        return $fields;
    }

    /**
     * Уровни способностей из снимка.
     *
     * @param array<string, mixed> $sheet Снимок.
     *
     * @return array<string, int> Код → уровень.
     *
     * @throws CharacterInvalidException Если карта битая.
     */
    private function abilityLevels(array $sheet): array
    {
        $levels = $sheet['abilityLevels'] ?? null;
        if (!is_array($levels)) {
            $this->reject();
        }

        $result = [];
        foreach ($levels as $code => $level) {
            if (!is_string($code) || $code === '' || !is_int($level)) {
                $this->reject();
            }

            $result[$code] = $level;
        }

        return $result;
    }

    /**
     * Характеристики из закупок снимка.
     *
     * @param array<string, mixed> $sheet Снимок.
     *
     * @return array<string, DimensionalNumber> Код → пара.
     *
     * @throws CharacterInvalidException Если список битый.
     */
    private function characteristics(array $sheet): array
    {
        if (isset($sheet['characteristics']) && is_array($sheet['characteristics'])) {
            return $this->liveCharacteristics($sheet['characteristics']);
        }

        $rows = $sheet['characteristicPurchases'] ?? null;
        if (!is_array($rows)) {
            $this->reject();
        }

        $seen = [];
        $result = [];
        foreach ($rows as $row) {
            $code = $this->purchaseCode($row, $seen);
            $result[$code] = $this->purchaseValue($row);
        }

        return $result;
    }

    /**
     * Живые характеристики снимка.
     *
     * @param array<mixed> $rows Строки.
     *
     * @return array<string, DimensionalNumber> Код → пара.
     *
     * @throws CharacterInvalidException Если список битый.
     */
    private function liveCharacteristics(array $rows): array
    {
        $seen = [];
        $result = [];
        foreach ($rows as $row) {
            $code = $this->purchaseCode($row, $seen);
            $value = is_array($row) ? ($row['value'] ?? null) : null;
            if (!is_array($value) || !is_int($value['base'] ?? null) || !is_int($value['size'] ?? null)) {
                $this->reject();
            }

            $result[$code] = new CharacteristicNumber($value['base'], $value['size']);
        }

        return $result;
    }

    /**
     * Код закупки. Повтор отклоняется.
     *
     * @param mixed $row Строка.
     * @param array<string, true> $seen Уже виденные коды.
     *
     * @return string Код.
     *
     * @throws CharacterInvalidException Если строки нет или код повторный.
     */
    private function purchaseCode(mixed $row, array &$seen): string
    {
        if (!is_array($row)) {
            $this->reject();
        }

        $code = $row['characteristicCode'] ?? null;
        if (!is_string($code) || $code === '' || isset($seen[$code])) {
            $this->reject();
        }

        $seen[$code] = true;

        return $code;
    }

    /**
     * Пара базы и размера.
     *
     * @param array<mixed> $row Строка закупки.
     *
     * @return DimensionalNumber Пара.
     *
     * @throws CharacterInvalidException Если value битый.
     */
    private function purchaseValue(array $row): DimensionalNumber
    {
        $value = $row['value'] ?? null;
        if (!is_array($value)) {
            $this->reject();
        }

        $base = $value['base'] ?? null;
        $size = $value['size'] ?? null;
        if (!is_int($base) || !is_int($size)) {
            $this->reject();
        }

        return new CharacteristicNumber($base, $size);
    }

    /**
     * Отказ до сборки контекста.
     *
     * @return never
     *
     * @throws CharacterInvalidException Всегда.
     */
    private function reject(): never
    {
        throw new CharacterInvalidException('Character formula context is invalid');
    }
}
