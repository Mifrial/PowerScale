import { createApp } from 'vue';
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

function detailOf(version: number, access: CardTableDetail['access'] = 'host'): CardTableDetail {
  return {
    table: { id: 1, name: 'Стол', version },
    access,
    mySeatId: 1,
    seats: [],
    zones: [],
    links: [],
    setup: null,
  } as unknown as CardTableDetail;
}

function createFakePort() {
  let listener: ((frame: CardTableSyncFrame) => void) | null = null;
  let onError: ((error: ActionFailure) => void) | null = null;
  let onOpen: (() => void) | null = null;
  const stop = vi.fn();
  const port: ICardTableRealtimePort = {
    subscribe: vi.fn((_tableId, nextListener, nextError, nextOpen) => {
      listener = nextListener;
      onError = nextError ?? null;
      onOpen = nextOpen ?? null;

      return stop;
    }),
    retryNow: vi.fn(),
    resetCursor: vi.fn(),
  };

  return {
    port,
    stop,
    emit: (frame: CardTableSyncFrame) => listener?.(frame),
    fail: (error: ActionFailure) => onError?.(error),
    opened: () => onOpen?.(),
  };
}

function mountPage(fakePort: ReturnType<typeof createFakePort>, getTable: ReturnType<typeof vi.fn>, tableId = 1) {
  registerCardTableRealtimePort(fakePort.port);
  registerCardTableApi({ getTable } as unknown as ICardTableApi);
  let page: ReturnType<typeof useCardTablePage> | undefined;
  const app = createApp({
    setup() {
      page = useCardTablePage(() => tableId);

      return () => null;
    },
  });
  app.use(createPinia());
  const root = document.createElement('div');
  app.mount(root);
  if (!page) throw new Error('page not mounted');

  return { page, app };
}

beforeEach(() => {
  serviceLocator.reset();
});

describe('useCardTableSync и useCardTablePage', () => {
  it('hello с равной версией не читает снапшот, расхождение — один снапшот на пачку кадров', async () => {
    const fake = createFakePort();
    const first = detailOf(3);
    const refreshed = detailOf(5);
    const getTable = vi.fn().mockResolvedValueOnce(first).mockResolvedValue(refreshed);
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(first));
    expect(fake.port.subscribe).toHaveBeenCalledTimes(1);
    expect(fake.port.resetCursor).toHaveBeenCalledTimes(1);

    fake.emit({ cursor: 3, version: 3, keys: [] });
    expect(getTable).toHaveBeenCalledTimes(1);
    expect(page.syncHealth.value.status).toBe('ok');

    fake.emit({ cursor: 4, version: 4, keys: [] });
    fake.emit({ cursor: 5, version: 5, keys: [] });
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    expect(page.detail.value?.table.version).toBe(5);
    expect(page.syncHealth.value.status).toBe('ok');
    app.unmount();
  });

  it('open не подключает поток; после join снапшот запускает подписку с resetCursor', async () => {
    const fake = createFakePort();
    const open = detailOf(1, 'open');
    const joined = detailOf(2, 'seat');
    const getTable = vi.fn().mockResolvedValueOnce(open).mockResolvedValue(joined);
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(open));
    expect(fake.port.subscribe).not.toHaveBeenCalled();

    page.setDetail(joined);
    await vi.waitFor(() => expect(fake.port.subscribe).toHaveBeenCalledTimes(1));
    expect(fake.port.resetCursor).toHaveBeenCalled();
    app.unmount();
  });

  it('CARD_TABLE_DENIED перечитывает снапшот, выходит из reserved и остаётся offline', async () => {
    const fake = createFakePort();
    const reserved = detailOf(3, 'reserved');
    const open = detailOf(4, 'open');
    const getTable = vi.fn().mockResolvedValueOnce(reserved).mockResolvedValue(open);
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(reserved));

    fake.fail(new ActionFailure('CARD_TABLE_DENIED', 'Нет доступа'));
    await vi.waitFor(() => expect(page.detail.value?.access).toBe('open'));
    expect(page.syncHealth.value.status).toBe('offline');
    expect(fake.stop).toHaveBeenCalled();
    app.unmount();
  });

  it('CARD_NOT_FOUND перечитывает снапшот один раз и не переподключается', async () => {
    const fake = createFakePort();
    const first = detailOf(3);
    const getTable = vi.fn().mockResolvedValue(first);
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(first));

    fake.fail(new ActionFailure('CARD_NOT_FOUND', 'Стол недоступен'));
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    expect(page.syncHealth.value.status).toBe('offline');
    expect(fake.port.subscribe).toHaveBeenCalledTimes(1);
    app.unmount();
  });

  it('applyDetail монотонен, load идёт через тот же конвейер, unmount отменяет запрос', async () => {
    const fake = createFakePort();
    const version5 = detailOf(5);
    const signals: AbortSignal[] = [];
    const getTable = vi
      .fn()
      .mockResolvedValueOnce(version5)
      .mockImplementation(
        (_id: number, signal?: AbortSignal) =>
          new Promise<CardTableDetail>((_resolve) => {
            if (signal) signals.push(signal);
          }),
      );
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(version5));

    page.setDetail(detailOf(4));
    expect(page.detail.value?.table.version).toBe(5);
    page.setDetail(detailOf(5));
    expect(page.detail.value?.table.version).toBe(5);

    void page.load();
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    expect(signals[0]?.aborted).toBe(false);
    app.unmount();
    expect(signals[0]?.aborted).toBe(true);
    expect(page.detail.value?.table.version).toBe(5);
  });

  it('onOpen переводит статус в ok после retrying/connecting', async () => {
    const fake = createFakePort();
    const first = detailOf(3);
    const getTable = vi.fn().mockResolvedValue(first);
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(first));
    fake.fail(new ActionFailure('INTERNAL', 'обрыв'));
    expect(page.syncHealth.value.status).toBe('retrying');
    page.retrySync();
    expect(page.syncHealth.value.status).toBe('connecting');
    fake.opened();
    expect(page.syncHealth.value.status).toBe('ok');
    fake.opened();
    expect(page.syncHealth.value.status).toBe('ok');
    app.unmount();
  });

  it('несколько refresh во время fetch последовательно запускают снапшоты до актуального', async () => {
    const fake = createFakePort();
    const version5 = detailOf(5);
    const resolvers: ((value: CardTableDetail) => void)[] = [];
    const getTable = vi
      .fn()
      .mockResolvedValueOnce(version5)
      .mockImplementation(
        () =>
          new Promise<CardTableDetail>((resolve) => {
            resolvers.push(resolve);
          }),
      );
    const { page, app } = mountPage(fake, getTable);
    await vi.waitFor(() => expect(page.detail.value).toEqual(version5));

    const firstRefresh = page.requestDetailRefresh();
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(2));
    void page.requestDetailRefresh();
    resolvers[0](detailOf(6));
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(3));
    void page.requestDetailRefresh();
    resolvers[1](detailOf(7));
    await vi.waitFor(() => expect(getTable).toHaveBeenCalledTimes(4));
    resolvers[2](detailOf(8));
    await firstRefresh;
    expect(page.detail.value?.table.version).toBe(8);
    app.unmount();
  });
});
