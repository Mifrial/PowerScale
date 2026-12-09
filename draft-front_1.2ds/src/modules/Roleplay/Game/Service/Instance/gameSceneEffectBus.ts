import { GameSceneEffectBus } from '@/modules/Roleplay/Game/Service/GameSceneEffectBus';

/** Очередь сцены общая на игру: диалог и холст живут в разных компонентах. */
export const gameSceneEffectBus = new GameSceneEffectBus();
