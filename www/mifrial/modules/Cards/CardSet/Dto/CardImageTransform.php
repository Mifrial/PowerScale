<?php

declare(strict_types=1);

namespace Mifrial\Cards\CardSet\Dto;

/**
 * Нормализованное положение и масштаб картинки внутри области карты.
 */
final class CardImageTransform
{
    /**
     * Создаёт преобразование картинки.
     *
     * @param float $scale Масштаб относительно cover-заполнения.
     * @param float $x Горизонтальный сдвиг в долях области.
     * @param float $y Вертикальный сдвиг в долях области.
     *
     * @return void
     */
    public function __construct(
        private readonly float $scale,
        private readonly float $x,
        private readonly float $y,
    ) {
    }

    /**
     * Масштаб.
     *
     * @return float Масштаб.
     */
    public function getScale(): float
    {
        return $this->scale;
    }

    /**
     * Горизонтальный сдвиг.
     *
     * @return float Доля области.
     */
    public function getX(): float
    {
        return $this->x;
    }

    /**
     * Вертикальный сдвиг.
     *
     * @return float Доля области.
     */
    public function getY(): float
    {
        return $this->y;
    }

    /**
     * Канонический JSON-вид.
     *
     * @return array{scale: float, x: float, y: float} Поля преобразования.
     */
    public function toArray(): array
    {
        return [
            'scale' => $this->scale,
            'x' => $this->x,
            'y' => $this->y,
        ];
    }
}
