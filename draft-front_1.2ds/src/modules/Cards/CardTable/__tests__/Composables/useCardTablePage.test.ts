import { createApp, ref } from 'vue';
import { createPinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import type { ICardTableApi } from '@/modules/Cards/CardTable/Interface/ICardTableApi';
import type { ICardTableRealtimePort } from '@/modules/Cards/CardTable/Interface/ICardTableRealtimePort';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import type { CardTableSyncFrame } from '@/modules/Cards/CardTable/Dto/Sync/CardTableSyncFrame';
import { registerCardTableApi, registerCardTableRealtimePort } from '@/modules/Cards/CardTable/init';
import { useCardTablePage } from '@/modules/Cards/CardTable/Composables/useCardTablePage';

function hotDetail(version: number, mySeatId: number, seatIds: number[] = [1, 2, 3]): CardTableDetail {
  return {
    table: {
      id: 1,
      hostId: 1,
      ruleset: 'dki',
      mode: 'commander',
      hotSeat: true,
      name: 'Хот-сит',
      status: 'running',
      version,
      chatId: null,
      turnSeatId: 1,
      round: 0,
      phase: '',
      createdAt: 1,
      updatedAt: 1,
      counters: [],
    },
    manifest: { code: 'dki', title: 'DKI', modes: [], types: [], tokenTypes: [] },
    seats: seatIds.map((id, index) => ({
      id,
      position: index + 1,
      userId: 1,
      reservedUserId: null,
      deckId: null,
      isHost: index === 0,
      handCount: 0,
      counters: [],
    })),
    setup: null,
    mySeatId,
    access: 'host',
    zones: [],
    links: [],
  };
}

function normalDetail(version: number, tableId = 1): CardTableDetail {
  return {
    ...hotDetail(version, 1),
    table: { ...hotDetail(version, 1).table, id: tableId, hotSeat: false },
  };
}

function createFakePort() {
  let listener: ((frame: CardTableSyncFrame) => void) | null = null;
  let onError: ((error: ActionFailure) => void) | null = null;
  let onOpen: (() => void) | null = null;
  const stop = vi.fn();
  const subscribe = vi.fn(
    (
      _tableId: number,
      _seatId: number | null,
      nextListener: (frame: CardTableSyncFrame) => void,
      nextError?: (error: ActionFailure) => void,
      nextOpen?: () => void,
    ) => {
      listener = nextListener;
      onError = nextError ?? null;
      onOpen = nextOpen ?? null;

      return stop;
    },
  );
  const port: ICardTableRealtimePort = {
    subscribe,
    retryNow: vi.fn(),
    resetCursor: vi.fn(),
  };

  return {
    port,
    stop,
    subscribedSeats: () => subscribe.mock.calls.map((call) => call[1]),
    emit: (frame: CardTableSyncFrame) => listener?.(frame),
    fail: (error: ActionFailure) => onError?.(error),
    opened: () => onOpen?.(),
  };
}

function mountPage(getTable: ReturnType<typeof vi.fn>, tableId?: { value: number }) {
  const fake = createFakePort();
  registerCardTableRealtimePort(fake.port);
  registerCardTableApi({ getTable } as unknown as ICardTableApi);
  let page: ReturnType<typeof useCardTablePage> | undefined;
  const app = createApp({
    setup() {
      page = useCardTablePage(() => tableId?.value ?? 1);

      return () => null;
    },
  });
  app.use(createPinia());
  const root = document.createElement('div');
  app.mount(root);
  if (!page) throw new Error('page not mounted');

  return { page, app, fake };
}

beforeEach(() => {
  serviceLocator.reset();
});

describe('useCardTablePage: активный стул, гонки и fallback', () => {
  it('переключает активный стул: абортит старый запрос, держит switching до текущего ответа и принимает ту же версию', async () => {
    const initial = hotDetail(3, 1);
    const seat2 = hotDetail(3, 2);
    let resolveSeat2: ((detail: CardTableDetail) => void) | undefined;
    const signals: (AbortSignal | undefined)[] = [];
    const getTable = vi
      .fn()
      .mockResolvedValueOnce(initial)
      .mockImplementationOnce(
        (_id: number, _seatId: number | null, signal?: AbortSignal) =>
          new Promise<CardTableDetail>((resolve) => {
            signals.push(signal);
            resolveSeat2 = resolve;
          }),
      );
    const { page, app, fake } = mountPage(getTable);
    await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(1));
    expect(page.activeSeatId.value).toBe(1);
    await vi.waitFor(() => expect(fake.subscribedSeats()).toContain(1));

    page.setActiveSeat(2);
    expect(page.activeSeatId.value).toBe(2);
    expect(page.switching.value).toBe(true);
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    expect(getTable).toHaveBeenLastCalledWith(1, 2, expect.any(AbortSignal));
    expect(page.switching.value).toBe(true);
    expect(page.detail.value?.mySeatId).toBe(1);
    expect(fake.subscribedSeats()).toContain(2);

    resolveSeat2?.(seat2);
    await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(2));
    expect(page.switching.value).toBe(false);
    expect(page.activeSeatId.value).toBe(2);
    app.unmount();
  });

  it('старый ответ другого стула (даже с большей версией) не перезаписывает detail и не утекает приватность', async () => {
    const initial = hotDetail(3, 1);
    const resolvers: ((detail: CardTableDetail) => void)[] = [];
    const signals: (AbortSignal | undefined)[] = [];
    const getTable = vi
      .fn()
      .mockResolvedValueOnce(initial)
      .mockImplementation(
        (_id: number, _seatId: number | null, signal?: AbortSignal) =>
          new Promise<CardTableDetail>((resolve) => {
            signals.push(signal);
            resolvers.push(resolve);
          }),
      );
    const { page, app } = mountPage(getTable);
    await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(1));

    page.setActiveSeat(2);
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    page.setActiveSeat(3);
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(3));
    expect(signals[0]?.aborted).toBe(true);
    expect(page.switching.value).toBe(true);

    resolvers[1]?.(hotDetail(4, 3));
    await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(3));
    expect(page.switching.value).toBe(false);
    expect(page.detail.value?.table.version).toBe(4);

    resolvers[0]?.(hotDetail(10, 2));
    await Promise.resolve();
    await Promise.resolve();
    expect(page.detail.value?.mySeatId).toBe(3);
    expect(page.detail.value?.table.version).toBe(4);
    expect(page.activeSeatId.value).toBe(3);
    app.unmount();
  });

  it('setDetail игнорирует отложенный ответ другого стула и просит refresh; после удаления активного стула принимает fallback', async () => {
    const initial = hotDetail(3, 2);
    const refresh = hotDetail(4, 2);
    let resolveRefresh: ((detail: CardTableDetail) => void) | undefined;
    const getTable = vi
      .fn()
      .mockResolvedValueOnce(initial)
      .mockImplementationOnce(
        () =>
          new Promise<CardTableDetail>((resolve) => {
            resolveRefresh = resolve;
          }),
      )
      .mockResolvedValue(refresh);
    const { page, app } = mountPage(getTable);
    await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(2));
    expect(page.activeSeatId.value).toBe(2);

    page.setDetail(hotDetail(5, 1));
    expect(page.detail.value?.mySeatId).toBe(2);
    expect(page.detail.value?.table.version).toBe(3);
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    expect(getTable).toHaveBeenLastCalledWith(1, 2, expect.any(AbortSignal));
    resolveRefresh?.(refresh);
    await vi.waitFor(() => expect(page.detail.value?.table.version).toBe(4));
    expect(page.detail.value?.mySeatId).toBe(2);
    expect(page.applyDetail(hotDetail(4, 1))).toBe(false);
    expect(page.detail.value?.mySeatId).toBe(2);

    page.setDetail(hotDetail(6, 1, [1, 3]));
    expect(page.detail.value?.mySeatId).toBe(1);
    expect(page.activeSeatId.value).toBe(1);
    expect(page.detail.value?.table.version).toBe(6);
    app.unmount();
  });

  it.each(['CARD_NOT_FOUND', 'CARD_TABLE_DENIED'])(
    'fallback %s невалидного активного стула: один раз null-запрос, синхронизация стула 1, без зацикливания',
    async (code) => {
      const initial = hotDetail(3, 1);
      const fallback = hotDetail(4, 1);
      const getTable = vi.fn().mockImplementation((_id: number, seatId: number | null) => {
        if (seatId === 2) {
          return Promise.reject(new ActionFailure(code, 'Стул недоступен', { field: 'seatId' }));
        }
        if (getTable.mock.calls.length === 1) return Promise.resolve(initial);

        return Promise.resolve(fallback);
      });
      const { page, app } = mountPage(getTable);
      await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(1));

      page.setActiveSeat(2);
      await vi.waitFor(() => expect(page.detail.value?.table.version).toBe(4));
      expect(page.activeSeatId.value).toBe(1);
      expect(page.switching.value).toBe(false);
      expect(page.error.value).toBeNull();
      expect(getTable.mock.calls.map((call) => call[1])).toEqual([null, 2, null]);
      await Promise.resolve();
      await Promise.resolve();
      expect(getTable).toHaveBeenCalledTimes(3);
      app.unmount();
    },
  );

  it('если fallback тоже упал, показывается ошибка fallback и запросы не зацикливаются', async () => {
    const initial = hotDetail(3, 1);
    const getTable = vi.fn().mockImplementation((_id: number, seatId: number | null) => {
      if (seatId === 2) {
        return Promise.reject(new ActionFailure('CARD_NOT_FOUND', 'Стул удалён'));
      }
      if (getTable.mock.calls.length === 1) return Promise.resolve(initial);

      return Promise.reject(new ActionFailure('INTERNAL', 'Нет связи'));
    });
    const { page, app } = mountPage(getTable);
    await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(1));

    page.setActiveSeat(2);
    await vi.waitFor(() => expect(page.error.value).toBe('Нет связи'));
    expect(page.detail.value?.table.version).toBe(3);
    expect(page.activeSeatId.value).toBeNull();
    expect(page.switching.value).toBe(false);
    expect(getTable.mock.calls.map((call) => call[1])).toEqual([null, 2, null]);
    await Promise.resolve();
    await Promise.resolve();
    expect(getTable).toHaveBeenCalledTimes(3);
    app.unmount();
  });

  it('смена tableId сбрасывает активный стул, switching, detail и ошибки', async () => {
    const tableId = ref(1);
    const first = hotDetail(3, 1);
    const second = normalDetail(1, 2);
    let calls = 0;
    const getTable = vi.fn().mockImplementation((id: number, seatId: number | null) => {
      calls += 1;
      if (id === 1 && seatId === null && calls === 1) return Promise.resolve(first);
      if (id === 1) return Promise.reject(new ActionFailure('CARD_NOT_FOUND', 'Стул недоступен'));

      return Promise.resolve(second);
    });
    const { page, app } = mountPage(getTable, tableId);
    await vi.waitFor(() => expect(page.detail.value?.table.id).toBe(1));
    expect(page.activeSeatId.value).toBe(1);

    tableId.value = 2;
    await vi.waitFor(() => expect(page.detail.value?.table.id).toBe(2));
    expect(page.activeSeatId.value).toBeNull();
    expect(page.switching.value).toBe(false);
    expect(page.error.value).toBeNull();
    expect(getTable).toHaveBeenLastCalledWith(2, null, expect.any(AbortSignal));
    app.unmount();
  });

  describe('useCardTablePage: устаревшие ответы не меняют активный стул/detail/SSE', () => {
    it('setDetail с меньшей версией при удалённом активном стуле и activeSeatId=null ничего не перезаписывает', async () => {
      const initial = hotDetail(5, 2);
      const getTable = vi.fn().mockResolvedValue(initial);
      const { page, app, fake } = mountPage(getTable);
      await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(2));
      expect(page.activeSeatId.value).toBe(2);
      await vi.waitFor(() => expect(fake.subscribedSeats()).toContain(2));
      const subscribedBefore = [...fake.subscribedSeats()];

      page.setDetail(hotDetail(4, 1, [1, 3]));
      await Promise.resolve();
      await Promise.resolve();
      expect(page.detail.value?.table.version).toBe(5);
      expect(page.detail.value?.mySeatId).toBe(2);
      expect(page.activeSeatId.value).toBe(2);
      expect(fake.subscribedSeats()).toEqual(subscribedBefore);

      page.activeSeatId.value = null;
      await vi.waitFor(() => expect(fake.subscribedSeats()).toContain(null));
      const subscribedWithNull = [...fake.subscribedSeats()];
      page.setDetail(hotDetail(4, 1));
      await Promise.resolve();
      await Promise.resolve();
      expect(page.detail.value?.table.version).toBe(5);
      expect(page.detail.value?.mySeatId).toBe(2);
      expect(page.activeSeatId.value).toBeNull();
      expect(fake.subscribedSeats()).toEqual(subscribedWithNull);
      app.unmount();
    });

    it('устаревший fallback с меньшей версией не меняет activeSeatId, detail и подписку', async () => {
      const initial = hotDetail(5, 1);
      const getTable = vi
        .fn()
        .mockResolvedValueOnce(initial)
        .mockRejectedValueOnce(new ActionFailure('CARD_NOT_FOUND', 'Стул удалён'))
        .mockResolvedValueOnce(hotDetail(4, 1));
      const { page, app, fake } = mountPage(getTable);
      await vi.waitFor(() => expect(page.detail.value?.mySeatId).toBe(1));
      await vi.waitFor(() => expect(fake.subscribedSeats()).toContain(1));

      page.setActiveSeat(2);
      await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(3));
      await vi.waitFor(() => expect(page.switching.value).toBe(false));
      const subscribedAfterSwitch = [...fake.subscribedSeats()];
      await Promise.resolve();
      await Promise.resolve();
      expect(page.detail.value?.table.version).toBe(5);
      expect(page.detail.value?.mySeatId).toBe(1);
      expect(page.activeSeatId.value).toBe(2);
      expect(page.error.value).toBeNull();
      expect(fake.subscribedSeats()).toEqual(subscribedAfterSwitch);
      app.unmount();
    });
  });
});
