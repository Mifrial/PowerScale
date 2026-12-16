import type { CardTableSyncKey } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncKey';

/** Кадр SSE-потока стола: курсор outbox, версия стола и безопасные ключи. */
export interface CardTableSyncFrame {
  cursor: number;
  version: number;
  keys: CardTableSyncKey[];
}
