import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Сектор взгляда: какой кадр брать и надо ли его отразить. */
export interface SceneStandeeSector {
  view: SceneStandeeView;
  mirrored: boolean;
}
