/** Параметры погоды локации. */
export interface SceneWeatherPreset {
  /** Множитель яркости бликов воды. */
  glintShare: number;
  /** Тайл мелкой шумовой ряби дождя, ипари. */
  rippleScaleIpari: number;
  /** Снос шумовой ряби дождя, ипари в секунду. */
  rippleSpeedIpari: number;
  /** Наклон нормалей от шумовой ряби дождя. */
  rippleBump: number;
  /** Ячейка сетки кругов от капель, ипари. */
  ringScaleIpari: number;
  /** Частота ударов капель: циклов жизни круга в секунду. */
  ringSpeed: number;
  /** Наклон нормалей от кругов на воде. */
  ringBump: number;
  /** Яркость светлого гребня круга. */
  ringGlint: number;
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
