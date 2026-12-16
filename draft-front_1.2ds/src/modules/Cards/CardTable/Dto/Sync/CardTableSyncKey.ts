/** Ключ изменения стола в SSE-кадре. */
export interface CardTableSyncKey {
  type: 'table' | 'seat' | 'zone' | 'card';
  id: number;
}
