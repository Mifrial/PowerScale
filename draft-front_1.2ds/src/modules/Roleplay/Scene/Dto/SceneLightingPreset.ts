/** Свет и тон мира для пресета освещения локации. */
export interface SceneLightingPreset {
  /** Направление на солнце в осях экрана. */
  sun: readonly [number, number, number];
  /** Цвет блика. */
  sunColor: readonly [number, number, number];
  /** Цвет неба в отражении. */
  skyColor: readonly [number, number, number];
  /** Множитель доли неба в поверхности воды. */
  skyIntensityShare: number;
  /** Множитель яркости бликов воды. */
  glintShare: number;
  /** Цвет тонировки содержательных слоёв. */
  worldTint: number;
  /** Яркость тонировки. */
  worldBrightness: number;
  /** Насыщенность тонировки. */
  worldSaturation: number;
  /** Доля яркости экранных капель: ночью дождь почти не читается. */
  rainAlphaShare: number;
}
