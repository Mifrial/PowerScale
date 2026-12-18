import type { Engine } from '@/modules/Core/Engine/Service/Engine';
import type { ActionError } from '@/modules/Core/Engine/Dto/ActionError';
import type { SseHandle } from '@/modules/Core/Engine/Dto/SseHandle';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ICardTableRealtimePort } from '@/modules/Cards/CardTable/Interface/ICardTableRealtimePort';
import type { CardTableSyncFrame } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncFrame';
import type { CardTableSyncKey } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncKey';

const RECONNECT_MIN_MS = 1000;
const RECONNECT_MAX_MS = 30000;
const RECONNECT_JITTER_MS = 500;
const TERMINAL_CODES = ['CARD_NOT_FOUND', 'CARD_TABLE_DENIED', 'INVALID_PARAMS'];
const KEY_TYPES: CardTableSyncKey['type'][] = ['table', 'seat', 'zone', 'card'];

/**
 * SSE /api/cards/sync: курсор хранится в окне, снапшот читает страница.
 */
export class CardTableRealtimeApi implements ICardTableRealtimePort {
  private lastCursor: number | null = null;
  private lastTableId: number | null = null;
  private lastSeatId: number | null = null;
  private tableId: number | null = null;
  private handle: SseHandle | null = null;
  private readonly listenersByTable = new Map<number, Set<(frame: CardTableSyncFrame) => void>>();
  private readonly errorListenersByTable = new Map<number, Set<(error: ActionFailure) => void>>();
  private readonly openListenersByTable = new Map<number, Set<() => void>>();
  private generation = 0;
  private closed = true;
  private terminal = false;
  private reconnectTimer: ReturnType<typeof setTimeout> | null = null;
  private backoffMs = RECONNECT_MIN_MS;

  constructor(private readonly engine: Engine) {}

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
      const errors = this.errorListenersByTable.get(tableId) ?? new Set<(error: ActionFailure) => void>();
      errors.add(onError);
      this.errorListenersByTable.set(tableId, errors);
    }
    if (onOpen !== undefined) {
      const opened = this.openListenersByTable.get(tableId) ?? new Set<() => void>();
      opened.add(onOpen);
      this.openListenersByTable.set(tableId, opened);
    }

    const activeSeatChanged = this.tableId === tableId && this.lastSeatId !== seatId;
    if (this.tableId !== null && this.tableId !== tableId) {
      const oldTableId = this.tableId;
      this.stopConnection();
      this.listenersByTable.delete(oldTableId);
      this.errorListenersByTable.delete(oldTableId);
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
    if (!this.closed) {
      if (activeSeatChanged) {
        this.terminal = false;
        this.backoffMs = RECONNECT_MIN_MS;
        this.clearReconnect();
        this.closeHandle();
        this.startConnection();
      }

      return () => this.unsubscribe(tableId, listener, onError, onOpen);
    }

    this.closed = false;
    this.terminal = false;
    this.backoffMs = RECONNECT_MIN_MS;
    this.startConnection();

    return () => this.unsubscribe(tableId, listener, onError, onOpen);
  }

  retryNow(): void {
    if (this.closed || this.terminal || this.tableId === null) return;
    this.clearReconnect();
    this.closeHandle();
    this.backoffMs = RECONNECT_MIN_MS;
    this.startConnection();
  }

  resetCursor(): void {
    this.lastCursor = null;
    this.terminal = false;
    if (this.closed || this.tableId === null) return;
    this.clearReconnect();
    this.closeHandle();
    this.backoffMs = RECONNECT_MIN_MS;
    this.startConnection();
  }

  private unsubscribe(
    tableId: number,
    listener: (frame: CardTableSyncFrame) => void,
    onError?: (error: ActionFailure) => void,
    onOpen?: () => void,
  ): void {
    const listeners = this.listenersByTable.get(tableId);
    listeners?.delete(listener);
    if (listeners?.size === 0) this.listenersByTable.delete(tableId);
    if (onError !== undefined) {
      const errors = this.errorListenersByTable.get(tableId);
      errors?.delete(onError);
      if (errors?.size === 0) this.errorListenersByTable.delete(tableId);
    }
    if (onOpen !== undefined) {
      const opened = this.openListenersByTable.get(tableId);
      opened?.delete(onOpen);
      if (opened?.size === 0) this.openListenersByTable.delete(tableId);
    }
    if (this.tableId === tableId && (listeners === undefined || listeners.size === 0)) this.stop();
  }

  private stop(): void {
    this.stopConnection();
    this.tableId = null;
    this.listenersByTable.clear();
    this.errorListenersByTable.clear();
    this.openListenersByTable.clear();
  }

  private stopConnection(): void {
    this.closed = true;
    this.terminal = false;
    this.closeHandle();
  }

  private closeHandle(): void {
    this.clearReconnect();
    this.generation += 1;
    this.handle?.close();
    this.handle = null;
  }

  private startConnection(): void {
    if (this.closed || this.terminal || this.tableId === null) return;
    this.generation += 1;
    this.open(this.generation);
  }

  private open(generation: number): void {
    const tableId = this.tableId;
    if (tableId === null) return;
    const seatId = this.lastSeatId;
    const query: Record<string, string | number | undefined> = { tableId };
    if (seatId !== null) query.seatId = seatId;
    if (this.lastCursor !== null) query.lastCursor = this.lastCursor;
    this.handle = this.engine.openSse('/cards/sync', query, {
      onOpen: () => {
        if (generation !== this.generation || this.closed || this.terminal) return;
        this.notifyOpen(tableId);
      },
      onEvent: (eventName, payload) => {
        if (generation !== this.generation || this.closed || this.terminal) return;
        if (eventName !== 'sync') return;
        const frame = this.parseFrame(payload);
        if (frame === null) return;
        this.applyFrame(tableId, frame);
      },
      onEnd: () => {
        if (generation !== this.generation || this.closed || this.terminal) return;
        this.handle = null;
        this.backoffMs = RECONNECT_MIN_MS;
        this.scheduleReconnect(generation);
      },
      onError: (error) => {
        if (generation !== this.generation || this.closed || this.terminal) return;
        this.handle = null;
        this.handleError(tableId, generation, error);
      },
    });
  }

  private handleError(tableId: number, generation: number, error: ActionError): void {
    const failure = new ActionFailure(error.code, error.message);
    for (const listener of this.errorListenersByTable.get(tableId) ?? []) listener(failure);
    if (TERMINAL_CODES.includes(error.code)) {
      this.terminal = true;
      this.clearReconnect();

      return;
    }
    this.scheduleReconnect(generation);
  }

  private scheduleReconnect(generation: number): void {
    if (generation !== this.generation || this.closed || this.terminal) return;
    this.clearReconnect();
    const delay = Math.min(RECONNECT_MAX_MS, this.backoffMs + Math.floor(Math.random() * RECONNECT_JITTER_MS));
    this.backoffMs = Math.min(RECONNECT_MAX_MS, this.backoffMs * 2);
    this.reconnectTimer = setTimeout(() => {
      this.reconnectTimer = null;
      if (generation !== this.generation || this.closed || this.terminal) return;
      this.startConnection();
    }, delay);
  }

  private clearReconnect(): void {
    if (this.reconnectTimer === null) return;
    clearTimeout(this.reconnectTimer);
    this.reconnectTimer = null;
  }

  private notifyOpen(tableId: number): void {
    for (const listener of this.openListenersByTable.get(tableId) ?? []) listener();
  }

  private applyFrame(tableId: number, frame: CardTableSyncFrame): void {
    this.lastCursor = frame.cursor;
    this.backoffMs = RECONNECT_MIN_MS;
    for (const listener of this.listenersByTable.get(tableId) ?? []) listener(frame);
  }

  private parseFrame(payload: unknown): CardTableSyncFrame | null {
    if (payload === null || typeof payload !== 'object') return null;
    const frame = payload as { cursor?: unknown; version?: unknown; keys?: unknown };
    if (!this.isInt(frame.cursor, 0) || !this.isInt(frame.version, 1) || !Array.isArray(frame.keys)) return null;
    const keys: CardTableSyncKey[] = [];
    for (const raw of frame.keys) {
      if (raw === null || typeof raw !== 'object') return null;
      const key = raw as { type?: unknown; id?: unknown };
      if (typeof key.type !== 'string' || !KEY_TYPES.includes(key.type as CardTableSyncKey['type'])) return null;
      if (!this.isInt(key.id, 1)) return null;
      keys.push({ type: key.type as CardTableSyncKey['type'], id: key.id });
    }

    return { cursor: frame.cursor, version: frame.version, keys };
  }

  private isInt(value: unknown, min: number): value is number {
    return typeof value === 'number' && Number.isInteger(value) && value >= min;
  }
}
