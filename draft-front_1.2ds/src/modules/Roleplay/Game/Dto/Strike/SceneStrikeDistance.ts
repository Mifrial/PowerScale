import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { ScenePortalKind } from '@/modules/Roleplay/Scene/Dto/ScenePortalLink';

/** Как получена дистанция: прямым отрезком или суммой через проём. */
export type SceneStrikePath = 'direct' | 'portal';

/** Дистанция удара по сцене: целые единицы для проверок и готовое ипари. */
export interface SceneStrikeDistance {
  /** Целые единицы сцены после округления: для тестов и диагностики. */
  units: number;
  /** Готовое `{base|size}`: `SceneUnits.toIpari` возвращает пару, не число. */
  ipari: DimensionalNumberValue;
  /** Прямой 3D-отрезок или сумма через парный проём. */
  path: SceneStrikePath;
  /** Вид проёма, если `path = 'portal'`; иначе null. */
  portalKind: ScenePortalKind | null;
}
