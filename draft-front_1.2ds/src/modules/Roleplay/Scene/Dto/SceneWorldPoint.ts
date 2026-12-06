/** Точка в мире корня стопки полей. */
export interface SceneWorldPoint {
  /** Координата x в мире корня. */
  x: number;
  /** Координата y в мире корня. */
  y: number;
  /** Абсолютная отметка: сумма `enclosure.elevation` по цепочке плюс локальная. */
  z: number;
  /** Верхнее поле цепочки, в чьих координатах задана точка. */
  rootBoardId: number;
}
