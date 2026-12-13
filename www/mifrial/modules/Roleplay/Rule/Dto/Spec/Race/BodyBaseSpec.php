<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Rule\Dto\Spec\Race;

use Mifrial\Roleplay\Rule\Value\DimensionalNumber;

/**
 * База тела: форма опоры и её размеры.
 *
 * Оси заданы в локальной системе базы: `width` — поперёк взгляда,
 * `depth` — вдоль. Прямоугольников и кругов нет: круг — эллипс с равными
 * осями, а капсула задаётся полной длиной tip-to-tip.
 */
final class BodyBaseSpec
{
    public const SHAPE_ELLIPSE = 'ellipse';
    public const SHAPE_CAPSULE = 'capsule';

    public const ORIENTATION_FIXED = 'fixed';
    public const ORIENTATION_FACING = 'facing';

    /**
     * Создаёт базу.
     *
     * @param string $shape Форма: ellipse или capsule.
     * @param DimensionalNumber $width Ширина.
     * @param DimensionalNumber $depth Глубина.
     * @param DimensionalNumber|null $length Полная длина капсулы или null.
     * @param string $orientation Ориентация: fixed или facing.
     * @param int|null $angle Угол фиксированной базы или null.
     *
     * @return void
     */
    public function __construct(
        private readonly string $shape,
        private readonly DimensionalNumber $width,
        private readonly DimensionalNumber $depth,
        private readonly ?DimensionalNumber $length = null,
        private readonly string $orientation = self::ORIENTATION_FIXED,
        private readonly ?int $angle = 0,
    ) {
    }

    /**
     * Гуманоидная база по умолчанию: круг диаметром один ипари.
     *
     * @return self База.
     */
    public static function humanoid(): self
    {
        return new self(
            self::SHAPE_ELLIPSE,
            new DimensionalNumber(1, 0),
            new DimensionalNumber(1, 0),
        );
    }

    /**
     * Форма.
     *
     * @return string Код.
     */
    public function getShape(): string
    {
        return $this->shape;
    }

    /**
     * Ширина.
     *
     * @return DimensionalNumber Размер.
     */
    public function getWidth(): DimensionalNumber
    {
        return $this->width;
    }

    /**
     * Глубина.
     *
     * @return DimensionalNumber Размер.
     */
    public function getDepth(): DimensionalNumber
    {
        return $this->depth;
    }

    /**
     * Полная длина капсулы.
     *
     * @return DimensionalNumber|null Длина или null.
     */
    public function getLength(): ?DimensionalNumber
    {
        return $this->length;
    }

    /**
     * Ориентация.
     *
     * @return string Код.
     */
    public function getOrientation(): string
    {
        return $this->orientation;
    }

    /**
     * Угол фиксированной базы.
     *
     * @return int|null Градусы или null.
     */
    public function getAngle(): ?int
    {
        return $this->angle;
    }
}
