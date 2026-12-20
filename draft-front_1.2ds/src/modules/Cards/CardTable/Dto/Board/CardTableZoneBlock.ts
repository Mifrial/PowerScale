import type { CardTableZoneEntry } from '@/modules/Cards/CardTable/Dto/Board/CardTableZoneEntry';

/**
 * Видимый блок зоны: одиночный слот или развёрнутая группа с якорем и участниками.
 * `startIndex` — позиция блока в плоском списке слотов (для подсказок сброса).
 */
export interface CardTableZoneBlock {
  anchor: CardTableZoneEntry;
  members: CardTableZoneEntry[];
  startIndex: number;
}
