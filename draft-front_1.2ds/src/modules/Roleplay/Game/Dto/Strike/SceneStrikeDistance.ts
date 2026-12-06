import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';

/** Дистанция удара по сцене: целые единицы для проверок и готовое ипари. */
export interface SceneStrikeDistance {
  /** Целые единицы сцены после округления: для тестов и диагностики. */
  units: number;
  /** Готовое `{base|size}`: `SceneUnits.toIpari` возвращает пару, не число. */
  ipari: DimensionalNumberValue;
}
