/** Прямоугольник кадра в листе, art-пиксели. */
export interface SceneEffectSheetRect {
  x: number;
  y: number;
  w: number;
  h: number;
}

/** Один кадр листа: где он лежит и сколько висит. */
export interface SceneEffectSheetFrame {
  frame: SceneEffectSheetRect;
  /** Длительность кадра, миллисекунды (как в Aseprite). */
  duration: number;
}

/** Метаданные листа в формате Aseprite с расширением `pixelfx`. */
export interface SceneEffectSheet {
  frames: SceneEffectSheetFrame[];
  meta: {
    image: string;
    size: { w: number; h: number };
    frameTags: { name: string; from: number; to: number; direction: string }[];
    pixelfx: {
      /** Идентификатор эффекта в библиотеке: `категория/имя`. */
      id: string;
      name: string;
      fps: number;
      loop: boolean;
      frames: number;
      /** Ширина и высота кадра, art-пиксели. */
      frameSize: number[];
      /** Точка привязки внутри кадра, art-пиксели. */
      pivot: number[];
      columns: number;
    };
  };
}
