import type { GameSceneMoveTarget } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneMoveTarget';
import type { SceneMovementPending } from '@/modules/Roleplay/Game/Dto/Scene/Movement/SceneMovementPending';

/** Остаток движения, переживающий перезагрузку страницы. */
export interface GameSceneMovementPendingRecord {
  pending: SceneMovementPending;
  /** Куда шёл маршрут: нужен, чтобы снова показать линию и цель. */
  target: GameSceneMoveTarget;
}
