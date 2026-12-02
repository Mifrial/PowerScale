<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Dto;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * Скорость участника по одной оси: результат последнего движения.
 *
 * Сырые данные — источник истины, `stepsPerActionPoint` — производная для
 * требования `current_speed`.
 */
final class CurrentSpeed
{
    /**
     * Создаёт скорость.
     *
     * @param DimensionalNumber $distance Пройденная дистанция.
     * @param int $actionPoints Потраченные ОД.
     * @param string|null $direction Направление движения или null.
     * @param DimensionalNumber $step Шаг персонажа на момент действия.
     * @param int $stepsPerActionPoint Производное число шагов за ОД.
     *
     * @return void
     */
    public function __construct(
        private readonly DimensionalNumber $distance,
        private readonly int $actionPoints,
        private readonly ?string $direction,
        private readonly DimensionalNumber $step,
        private readonly int $stepsPerActionPoint,
    ) {
    }

    /**
     * Нулевая скорость: действие без положительного движения.
     *
     * @return self Скорость.
     */
    public static function zero(): self
    {
        return new self(new DimensionalNumber(0, 0), 0, null, new DimensionalNumber(0, 0), 0);
    }

    /**
     * Пройденная дистанция.
     *
     * @return DimensionalNumber Дистанция.
     */
    public function getDistance(): DimensionalNumber
    {
        return $this->distance;
    }

    /**
     * Потраченные ОД.
     *
     * @return int ОД.
     */
    public function getActionPoints(): int
    {
        return $this->actionPoints;
    }

    /**
     * Направление движения.
     *
     * @return string|null Направление или null.
     */
    public function getDirection(): ?string
    {
        return $this->direction;
    }

    /**
     * Шаг персонажа на момент действия.
     *
     * @return DimensionalNumber Шаг.
     */
    public function getStep(): DimensionalNumber
    {
        return $this->step;
    }

    /**
     * Шагов за одно ОД.
     *
     * @return int Производное значение.
     */
    public function getStepsPerActionPoint(): int
    {
        return $this->stepsPerActionPoint;
    }

    /**
     * Сырая форма для JSON боя.
     *
     * @return array<string, mixed> Компонент оси.
     */
    public function toRaw(): array
    {
        return [
            'distance' => ['base' => $this->distance->getBase(), 'size' => $this->distance->getSize()],
            'actionPoints' => $this->actionPoints,
            'direction' => $this->direction,
            'step' => ['base' => $this->step->getBase(), 'size' => $this->step->getSize()],
            'stepsPerActionPoint' => $this->stepsPerActionPoint,
        ];
    }

    /**
     * Производная форма для требования и клиента.
     *
     * @return array{direction: string|null, stepsPerActionPoint: int} Компонент оси.
     */
    public function toDerived(): array
    {
        return [
            'direction' => $this->direction,
            'stepsPerActionPoint' => $this->stepsPerActionPoint,
        ];
    }
}
