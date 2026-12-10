import type { SceneStandeeView } from '@/modules/Roleplay/Scene/Enum/SceneStandeeView';

/** Набор кадров стендалки: по одному изображению на базовый вид. */
export interface SceneStandeePack {
  code: string;
  views: Record<SceneStandeeView, string>;
}
