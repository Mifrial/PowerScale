/** Состояние канала синхронизации стола для F17-индикатора. */
export interface CardTableSyncHealth {
  status: 'connecting' | 'ok' | 'retrying' | 'offline' | 'stopped';
  lastError: string | null;
}
