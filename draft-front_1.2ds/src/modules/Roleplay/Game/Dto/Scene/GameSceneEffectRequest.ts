import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePhpSceneVfxCue } from '@/modules/Roleplay/Game/Dto/GamePhpSceneVfxCue';

/** Геометрия площади: размер в ипари и ось, если игрок её задал. */
export interface GameSceneEffectArea {
  /** Длина конуса или радиус площади в ипари. */
  size: DimensionalNumberValue;
  /** Направление оси конуса, градусы 0..359; нет — взгляд кастера. */
  direction?: number;
}

/** Событие правила, которое просит сцену сыграть эффекты. */
export interface GameSceneEffectRequest {
  /** Какое событие случилось: успешное сотворение, попадание или взрыв отклонения. */
  trigger: 'cast' | 'hit' | 'burst';
  /** Эффекты из спеки правила. */
  cues: GamePhpSceneVfxCue[];
  /** Кто сотворил: для привязки caster. */
  casterKey: CombatEntityKey;
  /** Цели в порядке разрешения: для target и targets. */
  targetKeys: CombatEntityKey[];
  /**
   * Откуда пришёл удар — предыдущая цель цепи. Нужен направленным эффектам,
   * чтобы повернуть дугу и растянуть её на расстояние между целями.
   */
  fromKey?: CombatEntityKey;
  /**
   * Радиус волны в единицах поля: взрыв отклонения задаёт его мощью.
   * Нет — сцена берёт размер по умолчанию.
   */
  radius?: number;
  /**
   * Геометрия площадного каста: размер конуса в ипари и ось, если её задал
   * игрок. Нужна конусным эффектам, чтобы покрыть область целиком.
   */
  area?: GameSceneEffectArea;
  /**
   * Ключ каста. По нему вкладка, которая сотворила, не играет эффект второй раз,
   * когда то же событие приходит вложением в чат.
   */
  castKey?: string;
}
