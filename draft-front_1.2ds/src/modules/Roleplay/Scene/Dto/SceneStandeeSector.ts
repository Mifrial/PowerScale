import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/**
 * Сектор взгляда: базовый кадр, кадр для зеркального сектора и флаг отражения.
 * `mirrorView` не null, когда сектор может взять отдельный кадр вместо зеркала.
 */
export interface SceneStandeeSector {
  view: SceneStandeeView;
  mirrorView: SceneStandeeView | null;
  mirrored: boolean;
}
