/** Параметры погоды локации. */
export interface SceneWeatherPreset {
  /** Множитель яркости бликов воды. */
  glintShare: number;
  /** Ячейка сетки кругов от капель, ипари. */
  rippleScaleIpari: number;
  /** Частота ударов капель: циклов жизни круга в секунду. */
  rippleSpeedIpari: number;
  /** Наклон нормалей от кругов на воде. */
  rippleBump: number;
  /** Яркость светлого кольца круга. */
  rippleGlint: number;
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
