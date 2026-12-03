<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Рост расы: нижняя граница, среднее и верхняя граница.
 *
 * Персонаж выбирает рост внутри диапазона; без выбора берётся среднее.
 */
final class RaceHeight
{
    /**
     * Создаёт диапазон.
     *
     * @param DimensionalNumber $min Нижняя граница.
     * @param DimensionalNumber $average Среднее.
     * @param DimensionalNumber $max Верхняя граница.
     *
     * @return void
     */
    public function __construct(
        private readonly DimensionalNumber $min,
        private readonly DimensionalNumber $average,
        private readonly DimensionalNumber $max,
    ) {
    }

    /**
     * Нижняя граница.
     *
     * @return DimensionalNumber Рост.
     */
    public function getMin(): DimensionalNumber
    {
        return $this->min;
    }

    /**
     * Среднее.
     *
     * @return DimensionalNumber Рост.
     */
    public function getAverage(): DimensionalNumber
    {
        return $this->average;
    }

    /**
     * Верхняя граница.
     *
     * @return DimensionalNumber Рост.
     */
    public function getMax(): DimensionalNumber
    {
        return $this->max;
    }

    /**
     * Рост внутри диапазона включительно.
     *
     * @param DimensionalNumber $value Рост.
     *
     * @return bool true, если подходит.
     */
    public function contains(DimensionalNumber $value): bool
    {
        return $value->compare($this->min) >= 0 && $value->compare($this->max) <= 0;
    }

    /**
     * Прижимает рост к диапазону.
     *
     * @param DimensionalNumber $value Рост.
     *
     * @return DimensionalNumber Рост внутри диапазона.
     */
    public function clamp(DimensionalNumber $value): DimensionalNumber
    {
        if ($value->compare($this->min) < 0) {
            return $this->min;
        }

        if ($value->compare($this->max) > 0) {
            return $this->max;
        }

        return $value;
    }
}
