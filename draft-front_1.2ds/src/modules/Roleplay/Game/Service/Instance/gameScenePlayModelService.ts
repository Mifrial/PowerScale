import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';
import { GameScenePlayModelService } from '@/modules/Roleplay/Game/Service/GameScenePlayModelService';
import { GameSceneSurfaceService } from '@/modules/Roleplay/Game/Service/GameSceneSurfaceService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';

/** Общий экземпляр сервиса модели просмотра игровой сцены. */
export const gameScenePlayModelService = new GameScenePlayModelService(
  new GameSceneMapper(),
  gameScenePlayRosterService,
  new GameSceneSurfaceService(),
);
