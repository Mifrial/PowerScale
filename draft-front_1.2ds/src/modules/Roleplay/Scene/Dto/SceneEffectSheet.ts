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
      /**
       * Для зацикленных аур: по кадру признак «рисовать перед фигурой».
       *
       * Считается при запекании по движению шара вправо; остальные кадры
       * уходят за фигуру. Нет — аура всегда перед фигурой.
       */
      orbitFront?: boolean[];
      /** Доля масштаба фигуры для ауры; нет — `SCENE_FX_ACTOR.auraScale`. */
      orbitScale?: number;
      /**
       * Дальность конусного листа в art-пикселях от pivot до дуги.
       *
       * Нужна, чтобы масштабировать лист под длину конуса: край пламени
       * совпадает с дугой области. Нет — считается по ширине кадра.
       */
      reach?: number;
    };
  };
}
