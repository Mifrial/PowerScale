import type { SceneBoard } from '@/modules/Roleplay/Scene/Dto/SceneBoard';
import type { SceneElement } from '@/modules/Roleplay/Scene/Dto/SceneElement';
import type { SceneEnclosure } from '@/modules/Roleplay/Scene/Dto/SceneEnclosure';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';

/** Геометрия игровой сцены вместе с игровыми полями. */
export interface GameSceneGeometry extends GameSceneSummary {
  canEdit: boolean;
  boards: SceneBoard[];
  elements: SceneElement[];
  enclosures: SceneEnclosure[];
}
