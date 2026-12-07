/**
 * Конус заклинания на поле сцены.
 *
 * Угол тот же, что у переднего сектора движения: ±45° от взгляда. Направление
 * считается как `atan2(dy, dx)`, то есть 0° — вправо, дальше по часовой.
 */
export class SceneConeService {
  /**
   * Точка входит в конус.
   *
   * @param casterX Координата кастера по X.
   * @param casterY Координата кастера по Y.
   * @param facing Взгляд кастера, градусы.
   * @param targetX Координата цели по X.
   * @param targetY Координата цели по Y.
   * @param lengthUnits Длина конуса в единицах сцены.
   *
   * @returns true, если цель в конусе.
   */
  isInside(
    casterX: number,
    casterY: number,
    facing: number,
    targetX: number,
    targetY: number,
    lengthUnits: number,
  ): boolean {
    const dx = targetX - casterX;
    const dy = targetY - casterY;
    if (Math.hypot(dx, dy) > lengthUnits) {
      return false;
    }

    return this.angleDelta(this.direction(dx, dy), facing) <= 45;
  }

  /** Направление на цель в градусах 0..360. */
  private direction(dx: number, dy: number): number {
    const angle = (Math.atan2(dy, dx) * 180) / Math.PI;

    return angle < 0 ? angle + 360 : angle;
  }

  /** Кратчайшая разница направлений, 0..180. */
  private angleDelta(from: number, to: number): number {
    let delta = (to - from) % 360;
    if (delta > 180) delta -= 360;
    if (delta < -180) delta += 360;

    return Math.abs(delta);
  }
}
