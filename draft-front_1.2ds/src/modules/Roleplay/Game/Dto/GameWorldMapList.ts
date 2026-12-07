import type { GameWorldMap } from '@/modules/Roleplay/Game/Dto/GameWorldMap';

/** Набор карт игры, видимый текущему пользователю. */
export interface GameWorldMapList {
  maps: GameWorldMap[];
  canManage: boolean;
}
