import type { ScenePoint } from '@/modules/Roleplay/Scene/Dto/ScenePoint';
import { GAME_SPELL_CONE } from '@/modules/Roleplay/Game/Constant/Spell/GAME_SPELL_CONE';

/**
 * Конус заклинания на поле сцены.
 *
 * Раствор тот же, что у переднего сектора движения: ±45° от оси. Направление
 * считается как `atan2(dy, dx)`, то есть 0° — вправо, дальше по часовой.
 */
export class SceneConeService {
  /**
   * Точка входит в конус.
   *
   * @param casterX Координата кастера по X.
   * @param casterY Координата кастера по Y.
   * @param direction Направление оси конуса, градусы.
   * @param targetX Координата цели по X.
   * @param targetY Координата цели по Y.
   * @param lengthUnits Длина конуса в единицах сцены.
   *
   * @returns true, если цель в конусе.
   */
  isInside(
    casterX: number,
    casterY: number,
    direction: number,
    targetX: number,
    targetY: number,
    lengthUnits: number,
  ): boolean {
    const dx = targetX - casterX;
    const dy = targetY - casterY;
    if (Math.hypot(dx, dy) > lengthUnits) {
      return false;
    }

    const raw = Math.atan2(dy, dx) * (180 / Math.PI);
    const bearing = raw < 0 ? raw + 360 : raw;

    return this.angleDelta(bearing, direction) <= GAME_SPELL_CONE.halfAngle;
  }

  /**
   * Прижимает желаемое направление оси к фронтальной арке взгляда.
   *
   * @param facing Взгляд кастера, градусы.
   * @param desired Желаемое направление оси, градусы.
   * @param maxDeflection Допустимый доворот от взгляда, градусы.
   *
   * @returns Целое нормализованное направление 0..359.
   */
  clampDirection(facing: number, desired: number, maxDeflection: number = GAME_SPELL_CONE.maxDeflection): number {
    const from = this.normalizeDirection(facing);
    const delta = this.signedDelta(this.normalizeDirection(desired), from);
    const clamped = Math.max(-maxDeflection, Math.min(maxDeflection, delta));

    return this.normalizeDirection(from + clamped);
  }

  /**
   * Направление оси входит в передний сектор взгляда.
   *
   * @param facing Взгляд кастера, градусы.
   * @param direction Направление оси, градусы.
   * @param maxDeflection Допустимый доворот, градусы.
   *
   * @returns true, если доворот не больше предела.
   */
  isDirectionAllowed(
    facing: number,
    direction: number,
    maxDeflection: number = GAME_SPELL_CONE.maxDeflection,
  ): boolean {
    const delta = this.angleDelta(this.normalizeDirection(direction), this.normalizeDirection(facing));

    return delta <= maxDeflection;
  }

  /**
   * Нормализует направление в целое 0..359.
   *
   * @param direction Угол, градусы.
   *
   * @returns Целое направление.
   */
  normalizeDirection(direction: number): number {
    const rounded = Math.round(direction) % 360;

    return rounded < 0 ? rounded + 360 : rounded;
  }

  /**
   * Направление от точки к точке, целые градусы 0..359.
   *
   * @param from Начальная точка.
   * @param to Конечная точка.
   *
   * @returns Направление, градусы.
   */
  bearing(from: ScenePoint, to: ScenePoint): number {
    const angle = (Math.atan2(to[1] - from[1], to[0] - from[0]) * 180) / Math.PI;

    return this.normalizeDirection(angle);
  }

  /**
   * Контур сектора конуса.
   *
   * @param apex Вершина конуса.
   * @param direction Направление оси, градусы.
   * @param length Длина конуса, единицы сцены.
   * @param halfAngle Полуширина раствора, градусы.
   *
   * @returns Точки контура: вершина и дуга; замыкает контур рендерер.
   */
  outline(
    apex: ScenePoint,
    direction: number,
    length: number,
    halfAngle: number = GAME_SPELL_CONE.halfAngle,
    segments: number = GAME_SPELL_CONE.arcSegments,
  ): ScenePoint[] {
    const points: ScenePoint[] = [apex];
    const count = Math.max(1, Math.round(segments));
    for (let index = 0; index <= count; index += 1) {
      const angle = direction - halfAngle + ((halfAngle * 2) / count) * index;
      const radians = (angle * Math.PI) / 180;
      points.push([apex[0] + Math.cos(radians) * length, apex[1] + Math.sin(radians) * length]);
    }

    return points;
  }

  /**
   * Дуга допустимых направлений оси вокруг вершины.
   *
   * @param apex Вершина конуса.
   * @param facing Взгляд кастера, градусы.
   * @param length Длина конуса, единицы сцены.
   * @param maxDeflection Допустимый доворот оси, градусы.
   *
   * @returns Точки дуги от левого края арки к правому.
   */
  guide(
    apex: ScenePoint,
    facing: number,
    length: number,
    maxDeflection: number = GAME_SPELL_CONE.maxDeflection,
  ): ScenePoint[] {
    const radius = Math.max(GAME_SPELL_CONE.minGuideRadius, length * GAME_SPELL_CONE.guideRadiusFactor);
    const points: ScenePoint[] = [];
    const count = GAME_SPELL_CONE.guideSegments;
    for (let index = 0; index <= count; index += 1) {
      const angle = facing - maxDeflection + ((maxDeflection * 2) / count) * index;
      const radians = (angle * Math.PI) / 180;
      points.push([apex[0] + Math.cos(radians) * radius, apex[1] + Math.sin(radians) * radius]);
    }

    return points;
  }

  /** Кратчайшая разница направлений, 0..180. */
  private angleDelta(from: number, to: number): number {
    return Math.abs(this.signedDelta(to, from));
  }

  /** Кратчайшая знаковая разница направлений, −180..180. */
  private signedDelta(to: number, from: number): number {
    let delta = (to - from) % 360;
    if (delta > 180) delta -= 360;
    if (delta < -180) delta += 360;

    return delta;
  }
}
