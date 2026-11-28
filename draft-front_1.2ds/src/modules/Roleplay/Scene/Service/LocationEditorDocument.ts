import type { Router } from 'vue-router';
import type { SceneDetail } from '@/modules/Roleplay/Scene/Dto/SceneDetail';
import type { SceneSaveSnapshot } from '@/modules/Roleplay/Scene/Dto/SceneSaveSnapshot';
import type { SceneEditorDocument } from '@/modules/Roleplay/Scene/Interface/SceneEditorDocument';
import { SCENE_TOOLS } from '@/modules/Roleplay/Scene/Constant/Scene/SCENE_TOOLS';
import { getSceneApi } from '@/modules/Roleplay/Scene/init';

/** Куда писать имя открытой локации. */
interface LocationSceneStore {
  setCurrentSceneName(name: string): void;
}

/** Документ локации: `scene.*` и переходы страницы. */
export class LocationEditorDocument implements SceneEditorDocument {
  readonly tools = SCENE_TOOLS;

  constructor(
    private readonly sceneId: number,
    private readonly store: LocationSceneStore,
    private readonly router: Router,
  ) {}

  async load(): Promise<SceneDetail> {
    if (!Number.isFinite(this.sceneId) || this.sceneId <= 0) {
      throw new Error('Некорректный id локации');
    }

    const detail = await getSceneApi().get(this.sceneId);
    if (!detail.canEdit) {
      throw new Error('Нет прав на редактирование локации');
    }

    this.store.setCurrentSceneName(detail.name);

    return detail;
  }

  async saveGeometry(id: number, expectedVersion: number, snapshot: SceneSaveSnapshot): Promise<SceneDetail> {
    const detail = await getSceneApi().save({ id, expectedVersion, scene: snapshot });
    this.store.setCurrentSceneName(detail.name);

    return detail;
  }

  async archive(): Promise<void> {
    await getSceneApi().archive(this.sceneId);
    await this.router.push({ name: 'Scenes' });
  }
}
