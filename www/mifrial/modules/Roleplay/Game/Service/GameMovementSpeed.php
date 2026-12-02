<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

use Mifrial\Roleplay\Game\Dto\CurrentSpeed;
use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Выводит скорость из результата последнего движения.
 */
final class GameMovementSpeed
{
    /**
     * Скорость по дистанции, ОД, направлению и шагу.
     *
     * @param DimensionalNumber $distance Пройденная дистанция.
     * @param int $actionPoints Потраченные ОД.
     * @param string|null $direction Направление или null.
     * @param DimensionalNumber $step Шаг персонажа на момент действия.
     *
     * @return CurrentSpeed Скорость.
     */
    public function fromMovement(
        DimensionalNumber $distance,
        int $actionPoints,
        ?string $direction,
        DimensionalNumber $step,
    ): CurrentSpeed {
        return new CurrentSpeed(
            $distance,
            $actionPoints,
            $direction,
            $step,
            $this->stepsPerActionPoint($distance, $actionPoints, $step),
        );
    }

    /**
     * Нулевая скорость действия без движения.
     *
     * @return CurrentSpeed Скорость.
     */
    public function zero(): CurrentSpeed
    {
        return CurrentSpeed::zero();
    }

    /**
     * floor(точная дистанция / шаг / потраченные ОД).
     *
     * @param DimensionalNumber $distance Дистанция.
     * @param int $actionPoints ОД.
     * @param DimensionalNumber $step Шаг.
     *
     * @return int Шагов за ОД.
     */
    private function stepsPerActionPoint(
        DimensionalNumber $distance,
        int $actionPoints,
        DimensionalNumber $step,
    ): int {
        if ($actionPoints <= 0 || $distance->getBase() < 0 || $step->getBase() <= 0) {
            return 0;
        }

        return intdiv($distance->divide($step)->getQuotient(), $actionPoints);
    }
}
