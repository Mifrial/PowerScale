import type { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardTableSyncFrame } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncFrame';

/** Транспорт живого потока стола: кадры, открытие, повтор и сброс курсора. */
export interface ICardTableRealtimePort {
  subscribe(
    tableId: number,
    seatId: number | null,
    listener: (frame: CardTableSyncFrame) => void,
    onError?: (error: ActionFailure) => void,
    onOpen?: () => void,
  ): () => void;
  retryNow(): void;
  resetCursor(): void;
}
