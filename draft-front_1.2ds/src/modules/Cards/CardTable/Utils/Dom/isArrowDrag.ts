import { CARD_TABLE_BOARD } from '@/modules/Cards/CardTable/Constant/CardTableBoard';

/**
 * Тащится ли сейчас стрелка-аннотация (shift+перетаскивание карты).
 *
 * @param event Событие drag-and-drop.
 */
export function isArrowDrag(event: DragEvent): boolean {
  const types = event.dataTransfer?.types;

  return types !== undefined && Array.from(types).includes(CARD_TABLE_BOARD.cardArrowMime);
}
