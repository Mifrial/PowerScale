/** Параметры погоды локации. */
export interface SceneWeatherPreset {
  /** Множитель яркости бликов воды. */
  glintShare: number;
  /** Тайл мелкой ряби дождя, ипари. */
  rippleScaleIpari: number;
  /** Скорость ряби дождя, ипари в секунду. */
  rippleSpeedIpari: number;
  /** Наклон нормалей от ряби дождя. */
  rippleBump: number;
  /** Сколько капель рисуется поверх сцены. */
  dropCount: number;
  /** Скорость падения капель, экранов в секунду. */
  dropSpeed: number;
  /** Наклон капель по горизонтали. */
  dropSlant: number;
  /** Длина капли, пиксели. */
  dropLength: number;
  /** Непрозрачность капель. */
  dropAlpha: number;
}
