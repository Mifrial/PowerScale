/** Подпись дистанции у соседней фигуры во время перетаскивания. */
export interface SceneDistanceHint {
  boardId: number;
  /** Центр фигуры: подпись рисуется над ней. */
  x: number;
  y: number;
  radius: number;
  /** Готовая подпись в ипари. */
  text: string;
  /** Дистанция попала в контактную зону. */
  contact: boolean;
}
