<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Ability\Operation;

use Mifrial\Roleplay\Rule\Dto\Spec\Formula\DimensionalFormula;

/**
 * Ветка movement.
 */
final class MovementOperation implements ProcessOperation
{
    /**
     * Создаёт ветку.
     *
     * @param array<int, string> $horizontal Горизонтальные направления.
     * @param array<int, string> $vertical Вертикальные направления.
     * @param MovementAxisDistance|null $horizontalDistance Горизонтальная вилка.
     * @param MovementAxisDistance|null $verticalDistance Вертикальная вилка.
     * @param int|null $maxDegrees Свободный поворот.
     * @param bool $free Поворот свободен.
     * @param DimensionalFormula|null $stepHeight Предельная высота шага или null.
     * @param int $clearanceShift Сдвиг габарита движения в размерах.
     *
     * @return void
     */
    public function __construct(
        private readonly array $horizontal,
        private readonly array $vertical,
        private readonly ?MovementAxisDistance $horizontalDistance,
        private readonly ?MovementAxisDistance $verticalDistance,
        private readonly ?int $maxDegrees,
        private readonly bool $free,
        private readonly ?DimensionalFormula $stepHeight = null,
        private readonly int $clearanceShift = 0,
    ) {
    }

    /**
     * Дискриминатор.
     *
     * @return string Код.
     */
    public function getType(): string
    {
        return 'movement';
    }

    /**
     * Горизонтальные направления.
     *
     * @return array<int, string> Значение.
     */
    public function getHorizontal(): array
    {
        return $this->horizontal;
    }

    /**
     * Вертикальные направления.
     *
     * @return array<int, string> Значение.
     */
    public function getVertical(): array
    {
        return $this->vertical;
    }

    /**
     * Горизонтальная вилка.
     *
     * @return MovementAxisDistance|null Значение.
     */
    public function findHorizontalDistance(): ?MovementAxisDistance
    {
        return $this->horizontalDistance;
    }

    /**
     * Вертикальная вилка.
     *
     * @return MovementAxisDistance|null Значение.
     */
    public function findVerticalDistance(): ?MovementAxisDistance
    {
        return $this->verticalDistance;
    }

    /**
     * Свободный поворот.
     *
     * @return int|null Значение.
     */
    public function getMaxDegrees(): ?int
    {
        return $this->maxDegrees;
    }

    /**
     * Поворот свободен.
     *
     * @return bool Значение.
     */
    public function isFree(): bool
    {
        return $this->free;
    }

    /**
     * Предельная высота перепада для шага этой карточки.
     *
     * @return DimensionalFormula|null Формула или null, если карточка её не задаёт.
     */
    public function findStepHeight(): ?DimensionalFormula
    {
        return $this->stepHeight;
    }

    /**
     * Сдвиг габарита движения в размерах.
     *
     * Осторожное движение объявляет `-1`: тело проходит на размер уже.
     *
     * @return int Сдвиг.
     */
    public function getClearanceShift(): int
    {
        return $this->clearanceShift;
    }
}
