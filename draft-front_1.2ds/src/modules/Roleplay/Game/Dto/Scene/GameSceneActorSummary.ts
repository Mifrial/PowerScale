import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/**
 * Фигура, по которой кликнули на карте.
 *
 * `key` — тот же адрес боя, что у шкалы инициативы; у декора и объектов его нет.
 * `canSelect` учитывает права сервера (`canMove`) и то, что фигура уже выбрана.
 * Экранная точка нужна меню действий, чтобы открыться у курсора.
 */
export interface GameSceneActorSummary {
  pieceId: number;
  key: CombatEntityKey | null;
  name: string;
  canSelect: boolean;
  clientX: number;
  clientY: number;
}
