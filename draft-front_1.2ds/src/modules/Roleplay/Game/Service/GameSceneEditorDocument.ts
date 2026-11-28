import type { Router } from 'vue-router';
import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';
import type { SceneSaveSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneSaveSnapshot';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import { SCENE_TOOLS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_TOOLS';
import { GAME_SCENE_TOOLS } from '@/modules/Roleplay/Game/Constant/Game/GAME_SCENE_TOOLS';
import { getGameSceneApi } from '@/modules/Roleplay/Game/init';
import { GameSceneMapper } from '@/modules/Roleplay/Game/Service/GameSceneMapper';

/** Документ игровой сцены для общего редактора геометрии. */
export class GameSceneEditorDocument implements SceneEditorDocument {
  /** Локационные инструменты плюс зоны расстановки. */
  readonly tools = [...SCENE_TOOLS, ...GAME_SCENE_TOOLS];

  private gameId: number | null = null;

  constructor(
    private readonly sceneId: number,
    private readonly router: Router,
  ) {}

  async load(): Promise<SceneDetail> {
    if (!Number.isFinite(this.sceneId) || this.sceneId <= 0) {
      throw new Error('Некорректный id сцены');
    }

    const geometry = await getGameSceneApi().getGeometry(this.sceneId);
    if (!geometry.canEdit) {
      throw new Error('Нет прав на редактирование сцены');
    }
    if (geometry.status === 'finished') {
      throw new Error('Завершённую сцену нельзя редактировать');
    }

    this.gameId = geometry.gameId;

    return new GameSceneMapper().toDetail(geometry);
  }

  async saveGeometry(id: number, expectedVersion: number, snapshot: SceneSaveSnapshot): Promise<SceneDetail> {
    await getGameSceneApi().save({ sceneId: id, expectedGeometryVersion: expectedVersion, scene: snapshot });
    const geometry = await getGameSceneApi().getGeometry(id);
    this.gameId = geometry.gameId;

    return new GameSceneMapper().toDetail(geometry);
  }

  async archive(): Promise<void> {
    if (this.gameId === null) {
      await this.router.push({ name: 'Games' });

      return;
    }

    await this.router.push({
      name: 'GameSceneDetail',
      params: { id: this.gameId, sceneId: this.sceneId },
    });
  }
}
