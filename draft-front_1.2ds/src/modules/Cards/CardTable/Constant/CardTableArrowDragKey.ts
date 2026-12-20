import type { InjectionKey } from 'vue';

/** Shift+перетаскивание карты: нарисовать стрелку-аннотацию от карты к карте. */
export interface CardTableArrowDragHandlers {
  start: (cardId: number) => void;
  complete: (fromCardId: number, toCardId: number) => void;
  cancel: () => void;
}

export const CARD_TABLE_ARROW_DRAG_KEY: InjectionKey<CardTableArrowDragHandlers> = Symbol('cardTableArrowDrag');
