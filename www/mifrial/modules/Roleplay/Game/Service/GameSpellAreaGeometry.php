<?php

declare(strict_types=1);

namespace Mifrial\Roleplay\Game\Service;

/**
 * Геометрия конуса заклинания на поле сцены.
 *
 * Конус плоский и локальный для поля: центр кастера, ось конуса и длина в
 * единицах сцены. Раствор конуса — ±45° от оси. Ось можно смещать только в
 * пределах переднего сектора взгляда (±45°), поэтому весь конус остаётся в
 * передней половине вокруг кастера.
 */
final class GameSpellAreaGeometry
{
    /**
     * Создаёт геометрию конуса.
     *
     * @param GameMovementSectors $sectors Сектора движения.
     *
     * @return void
     */
    public function __construct(private readonly GameMovementSectors $sectors)
    {
    }

    /**
     * Точка входит в конус.
     *
     * @param int $casterX Координата кастера по X.
     * @param int $casterY Координата кастера по Y.
     * @param int $direction Направление оси конуса, градусы.
     * @param int $targetX Координата цели по X.
     * @param int $targetY Координата цели по Y.
     * @param int $lengthUnits Длина конуса в единицах сцены.
     *
     * @return bool true, если цель в конусе.
     */
    public function isInside(
        int $casterX,
        int $casterY,
        int $direction,
        int $targetX,
        int $targetY,
        int $lengthUnits,
    ): bool {
        $dx = $targetX - $casterX;
        $dy = $targetY - $casterY;
        if (hypot($dx, $dy) > $lengthUnits) {
            return false;
        }

        return $this->sectors->classify($this->direction($dx, $dy), $direction) === GameMovementSectors::FRONT;
    }

    /**
     * Направление оси входит в передний сектор взгляда.
     *
     * @param int $facing Взгляд кастера, градусы.
     * @param int $direction Направление оси конуса, градусы.
     *
     * @return bool true, если доворот не больше 45°.
     */
    public function isDirectionAllowed(int $facing, int $direction): bool
    {
        return $this->sectors->classify((float) $direction, (float) $facing) === GameMovementSectors::FRONT;
    }

    /**
     * Направление на цель в градусах 0..360.
     *
     * @param int $dx Разница по X.
     * @param int $dy Разница по Y.
     *
     * @return float Направление.
     */
    private function direction(int $dx, int $dy): float
    {
        $angle = rad2deg(atan2($dy, $dx));

        return $angle < 0.0 ? $angle + 360.0 : $angle;
    }
}
