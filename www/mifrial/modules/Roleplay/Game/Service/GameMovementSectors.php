<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

/**
 * Сектор движения относительно взгляда фигуры.
 *
 * Классификация локальна для движения: `front` ±45°, `flank` до 135°,
 * `rear` до 180°. Углы — градусы, `facing` — абсолютное направление взгляда.
 */
final class GameMovementSectors
{
    public const FRONT = 'front';

    public const FLANK = 'flank';

    public const REAR = 'rear';

    /**
     * Сектор направления относительно взгляда.
     *
     * @param float $direction Абсолютное направление движения, градусы.
     * @param float $facing Абсолютное направление взгляда, градусы.
     *
     * @return string `front`, `flank` или `rear`.
     */
    public function classify(float $direction, float $facing): string
    {
        $delta = abs($this->shortestDelta($direction, $facing));
        if ($delta <= 45.0) {
            return self::FRONT;
        }

        if ($delta <= 135.0) {
            return self::FLANK;
        }

        return self::REAR;
    }

    /**
     * Сектор входит в разрешённые направления.
     *
     * @param float $direction Абсолютное направление движения, градусы.
     * @param float $facing Абсолютное направление взгляда, градусы.
     * @param array<int, string> $allowed Разрешённые сектора.
     *
     * @return bool true, если сектор разрешён.
     */
    public function allows(float $direction, float $facing, array $allowed): bool
    {
        return in_array($this->classify($direction, $facing), $allowed, true);
    }

    /**
     * Кратчайшая разница направлений в диапазоне −180…180.
     *
     * @param float $direction Направление.
     * @param float $facing Взгляд.
     *
     * @return float Разница.
     */
    private function shortestDelta(float $direction, float $facing): float
    {
        $delta = fmod($direction - $facing, 360.0);
        if ($delta > 180.0) {
            $delta -= 360.0;
        } elseif ($delta < -180.0) {
            $delta += 360.0;
        }

        return $delta;
    }
}
