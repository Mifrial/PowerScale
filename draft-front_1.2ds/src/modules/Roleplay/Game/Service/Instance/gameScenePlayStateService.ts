import { GameScenePlayStateService } from '@/modules/Roleplay/Game/Service/GameScenePlayStateService';
import { gameScenePlayRosterService } from '@/modules/Roleplay/Game/Service/Instance/gameScenePlayRosterService';

/** Общий экземпляр сервиса состояний игровой сцены. */
export const gameScenePlayStateService = new GameScenePlayStateService(gameScenePlayRosterService);
