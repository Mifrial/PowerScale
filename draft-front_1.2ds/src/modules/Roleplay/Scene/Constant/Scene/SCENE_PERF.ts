/**
 * Диагностика рендера сцены.
 *
 * История короткая: панель показывает свежие кадры, а не среднее за минуту.
 * Шаблон программного растеризатора нужен, чтобы отличить software WebGL от
 * обычного аппаратного пути.
 */
export const SCENE_PERF = {
  sampleHistory: 240,
  sampleIntervalMs: 500,
  softwareRendererPattern: /swiftshader|llvmpipe|software|basic render|warp/i,
} as const;
