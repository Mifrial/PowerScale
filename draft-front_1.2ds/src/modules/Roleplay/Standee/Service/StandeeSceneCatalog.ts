import type { ISceneStandeeCatalog } from '@/modules/Roleplay/Scene/Interface/ISceneStandeeCatalog';
import type { SceneStandeeFrameSource } from '@/modules/Roleplay/Scene/Dto/SceneStandeeFrameSource';
import type { SceneStandeeGeometry } from '@/modules/Roleplay/Scene/Dto/SceneStandeeGeometry';
import type { SceneStandeePack } from '@/modules/Roleplay/Scene/Dto/SceneStandeePack';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';
import type { StandeePack } from '@/modules/Roleplay/Standee/Dto/StandeePack';
import { useStandeeCatalogStore } from '@/modules/Roleplay/Standee/Store/standeeCatalog';

/** Проценты админки → множитель сцены. */
function ratio(percent: number | null | undefined): number | null {
  return percent === null || percent === undefined ? null : percent / 100;
}

/** Переводит каталог моделек в форму, которую рисует сцена. */
export class StandeeSceneCatalog implements ISceneStandeeCatalog {
  /** Набор для сцены по коду. */
  pack(code: string): SceneStandeePack | null {
    const pack = useStandeeCatalogStore().byCode.get(code);

    return pack === undefined ? null : this.toScene(pack);
  }

  /** Догружает каталог перед загрузкой текстур. */
  prepare(): Promise<void> {
    return useStandeeCatalogStore().ensureLoaded();
  }

  /** Отбрасывает поля админки и кадры без файла, проценты переводит в множитель. */
  private toScene(pack: StandeePack): SceneStandeePack {
    const views: Partial<Record<SceneStandeeView, SceneStandeeFrameSource>> = {};
    for (const [view, frame] of Object.entries(pack.views)) {
      if (frame === undefined || frame.publicId === null) continue;
      views[view as SceneStandeeView] = {
        publicId: frame.publicId,
        offsetX: frame.offsetX,
        offsetY: frame.offsetY,
        scale: ratio(frame.scale),
      };
    }

    const geometry: SceneStandeeGeometry = {
      ...pack.geometry,
      scale: ratio(pack.geometry.scale) ?? 1,
    };

    return { code: pack.code, revision: pack.revision, geometry, views };
  }
}
