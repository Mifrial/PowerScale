import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/**
 * Мост из сцены в бой.
 *
 * Бой связан со сценой: сервер сам создаёт и снимает фигуры, поэтому
 * добавление участника в сцену и в бой — одно действие. Оболочка передаёт
 * мост рабочей области сцены; страницы без боя его не передают.
 */
export interface GameSceneBattleRosterBridge {
  /** Бой открыт и состав синхронизируется со сценой. */
  isActive: () => boolean;
  /** Добавить участников в бой; сервер создаёт неразмещённые фигуры. */
  add: (keys: CombatEntityKey[]) => Promise<boolean>;
  /** Убрать участника из боя и со сцены. */
  remove: (key: CombatEntityKey) => Promise<boolean>;
}
