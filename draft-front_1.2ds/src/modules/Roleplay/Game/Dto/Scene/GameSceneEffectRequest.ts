import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePhpSceneVfxCue } from '@/modules/Roleplay/Game/Dto/GamePhpSceneVfxCue';

/** Событие правила, которое просит сцену сыграть эффекты. */
export interface GameSceneEffectRequest {
  /** Какое событие случилось: успешное сотворение или попадание. */
  trigger: 'cast' | 'hit';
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
   * Ключ каста. По нему вкладка, которая сотворила, не играет эффект второй раз,
   * когда то же событие приходит вложением в чат.
   */
  castKey?: string;
}
