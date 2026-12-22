import type { SceneStandeeFrameSource } from '@/modules/Roleplay/Scene/Dto/SceneStandeeFrameSource';
import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Выбранный для сектора кадр: вид, источник и признак отражения. */
export interface SceneStandeeFrameSelection {
  view: SceneStandeeView;
  source: SceneStandeeFrameSource;
  mirrored: boolean;
}
