import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardTableRealtimePort } from '@/modules/Cards/CardTable/Interface/ICardTableRealtimePort';
import type { CardTableSyncFrame } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncFrame';
import { cardTableStore } from '@/modules/Cards/CardTable/Mock/cardTableStore';
import { mockCardTableBase } from '@/modules/Cards/CardTable/Mock/mockCardTableBase';

const DEFAULT_POLL_INTERVAL_MS = 250;
const MEMBER_RELATIONS = ['host', 'seat', 'reserved'];

/**
 * In-memory транспорт SSE-контракта: опрос версии стола и курсор = версия.
 */
export class MockCardTableRealtimePort implements ICardTableRealtimePort {
  private readonly listenersByTable = new Map<number, Set<(frame: CardTableSyncFrame) => void>>();
  private readonly errorsByTable = new Map<number, Set<(error: ActionFailure) => void>>();
  private readonly openListenersByTable = new Map<number, Set<() => void>>();
  private tableId: number | null = null;
  private lastTableId: number | null = null;
  private lastSeatId: number | null = null;
  private lastCursor: number | null = null;
  private timer: ReturnType<typeof setInterval> | null = null;

  constructor(private readonly pollIntervalMs: number = DEFAULT_POLL_INTERVAL_MS) {}

  subscribe(
    tableId: number,
    seatId: number | null,
    listener: (frame: CardTableSyncFrame) => void,
    onError?: (error: ActionFailure) => void,
    onOpen?: () => void,
  ): () => void {
    const listeners = this.listenersByTable.get(tableId) ?? new Set<(frame: CardTableSyncFrame) => void>();
    listeners.add(listener);
    this.listenersByTable.set(tableId, listeners);
    if (onError !== undefined) {
      const errors = this.errorsByTable.get(tableId) ?? new Set<(error: ActionFailure) => void>();
      errors.add(onError);
      this.errorsByTable.set(tableId, errors);
    }
    if (onOpen !== undefined) {
      const opened = this.openListenersByTable.get(tableId) ?? new Set<() => void>();
      opened.add(onOpen);
      this.openListenersByTable.set(tableId, opened);
    }

    const activeSeatChanged = this.tableId === tableId && this.lastSeatId !== seatId;
    if (this.tableId !== null && this.tableId !== tableId) {
      const oldTableId = this.tableId;
      this.stopTimer();
      this.listenersByTable.delete(oldTableId);
      this.errorsByTable.delete(oldTableId);
      this.openListenersByTable.delete(oldTableId);
    }
    if (this.lastTableId !== tableId) {
      this.lastCursor = null;
      this.lastTableId = tableId;
      this.lastSeatId = seatId;
    } else if (this.lastSeatId !== seatId) {
      this.lastCursor = null;
      this.lastSeatId = seatId;
    }
    this.tableId = tableId;
    if (activeSeatChanged) {
      this.stopTimer();
      this.startSession(true);
    } else if (this.timer === null) {
      this.startSession(false);
    }

    return () => this.unsubscribe(tableId, seatId, listener, onError, onOpen);
  }

  retryNow(): void {
    if (this.tableId === null) return;
    this.stopTimer();
    this.resume(false);
  }

  resetCursor(): void {
    this.lastCursor = null;
    if (this.tableId === null) return;
    this.stopTimer();
    this.resume(true);
  }

  reset(): void {
    this.stopTimer();
    this.listenersByTable.clear();
    this.errorsByTable.clear();
    this.openListenersByTable.clear();
    this.tableId = null;
    this.lastTableId = null;
    this.lastSeatId = null;
    this.lastCursor = null;
  }

  private unsubscribe(
    tableId: number,
    seatId: number | null,
    listener: (frame: CardTableSyncFrame) => void,
    onError?: (error: ActionFailure) => void,
    onOpen?: () => void,
  ): void {
    const listeners = this.listenersByTable.get(tableId);
    listeners?.delete(listener);
    if (listeners?.size === 0) this.listenersByTable.delete(tableId);
    if (onError !== undefined) {
      const errors = this.errorsByTable.get(tableId);
      errors?.delete(onError);
      if (errors?.size === 0) this.errorsByTable.delete(tableId);
    }
    if (onOpen !== undefined) {
      const opened = this.openListenersByTable.get(tableId);
      opened?.delete(onOpen);
      if (opened?.size === 0) this.openListenersByTable.delete(tableId);
    }
    if (this.tableId === tableId && (listeners === undefined || listeners.size === 0)) {
      this.stopTimer();
      this.tableId = null;
      this.lastSeatId = seatId;
      this.listenersByTable.clear();
      this.errorsByTable.clear();
      this.openListenersByTable.clear();
    }
  }

  private startSession(forceHello: boolean): void {
    if (this.tableId === null) return;
    this.resume(forceHello);
  }

  private resume(forceHello: boolean): void {
    const tableId = this.tableId;
    if (tableId === null) return;
    if (!this.validateAccess(tableId, this.lastSeatId)) return;
    if (forceHello || this.lastCursor === null) {
      this.emitHello(tableId);
    } else {
      this.checkTable(tableId);
    }
    this.notifyOpen(tableId);
    this.startTimer();
  }

  private startTimer(): void {
    if (this.timer !== null) return;
    this.timer = setInterval(() => this.poll(), this.pollIntervalMs);
  }

  private stopTimer(): void {
    if (this.timer === null) return;
    clearInterval(this.timer);
    this.timer = null;
  }

  private poll(): void {
    if (this.tableId === null) return;
    this.checkTable(this.tableId);
  }

  private validateAccess(tableId: number, seatId: number | null): boolean {
    try {
      const table = cardTableStore.getTables().find((entry) => entry.id === tableId);
      if (table === undefined) throw new ActionFailure('CARD_NOT_FOUND', 'Стол недоступен');
      const seats = cardTableStore.getSeats().filter((seat) => seat.tableId === tableId);
      const relation = mockCardTableBase.getRelation(table, seats, mockCardTableBase.MOCK_USER_ID);
      if (relation === 'none') throw new ActionFailure('CARD_NOT_FOUND', 'Стол недоступен');
      if (!MEMBER_RELATIONS.includes(relation)) {
        throw new ActionFailure('CARD_TABLE_DENIED', 'Доступ к столу запрещён');
      }
      mockCardTableBase.resolveActiveSeat(table, seats, seatId);

      return true;
    } catch (error) {
      const failure = error instanceof ActionFailure ? error : new ActionFailure('CARD_NOT_FOUND', 'Стол недоступен');
      this.stopTimer();
      this.notifyError(tableId, failure);

      return false;
    }
  }

  private checkTable(tableId: number): void {
    if (!this.validateAccess(tableId, this.lastSeatId)) return;
    const table = cardTableStore.getTables().find((entry) => entry.id === tableId);
    if (table === undefined) {
      this.stopTimer();
      this.notifyError(tableId, new ActionFailure('CARD_NOT_FOUND', 'Стол недоступен'));

      return;
    }
    if (this.lastCursor === null) {
      this.emitHello(tableId);

      return;
    }
    if (table.version > this.lastCursor) {
      this.lastCursor = table.version;
      this.notifyFrame(tableId, {
        cursor: table.version,
        version: table.version,
        keys: [{ type: 'table', id: tableId }],
      });
    }
  }

  private emitHello(tableId: number): void {
    const table = cardTableStore.getTables().find((entry) => entry.id === tableId);
    if (table === undefined) {
      this.notifyError(tableId, new ActionFailure('CARD_NOT_FOUND', 'Стол недоступен'));

      return;
    }
    this.lastCursor = table.version;
    this.notifyFrame(tableId, { cursor: table.version, version: table.version, keys: [] });
  }

  private notifyOpen(tableId: number): void {
    for (const listener of this.openListenersByTable.get(tableId) ?? []) listener();
  }

  private notifyFrame(tableId: number, frame: CardTableSyncFrame): void {
    for (const listener of this.listenersByTable.get(tableId) ?? []) listener(frame);
  }

  private notifyError(tableId: number, error: ActionFailure): void {
    for (const listener of this.errorsByTable.get(tableId) ?? []) listener(error);
  }
}
