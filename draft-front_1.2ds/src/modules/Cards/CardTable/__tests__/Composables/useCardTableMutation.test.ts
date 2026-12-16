import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { serviceLocator } from '@/modules/Core/Engine/Service/ServiceLocator';
import type { ICardTableApi } from '@/modules/Cards/CardTable/Interface/ICardTableApi';
import type { CardTableDetail } from '@/modules/Cards/CardTable/Dto/CardTableDetail';
import { registerCardTableApi } from '@/modules/Cards/CardTable/init';
import { useCardTableMutation } from '@/modules/Cards/CardTable/Composables/useCardTableMutation';

const detailOne = { table: { id: 1, version: 5 } } as CardTableDetail;
const detailTwo = { table: { id: 1, version: 6 } } as CardTableDetail;

beforeEach(() => {
  serviceLocator.reset();
});

describe('useCardTableMutation', () => {
  it('при CARD_CONFLICT перечитывает состояние и не предлагает retry старым запросом', async () => {
    const getTable = vi.fn().mockResolvedValue(detailTwo);
    registerCardTableApi({ getTable } as unknown as ICardTableApi);
    const onUpdated = vi.fn();
    const mutation = useCardTableMutation(onUpdated);
    const action = vi
      .fn()
      .mockRejectedValue(
        new ActionFailure('CARD_CONFLICT', 'Конфликт версий', { expectedVersion: 4, actualVersion: 5 }),
      );

    await mutation.run(1, action);
    expect(action).toHaveBeenCalledTimes(1);
    expect(getTable).toHaveBeenCalledWith(1);
    expect(onUpdated).toHaveBeenCalledWith(detailTwo);
    expect(mutation.conflict.value).toBe(true);
    expect(mutation.canRetry.value).toBe(false);
    mutation.retry();
    expect(action).toHaveBeenCalledTimes(1);
  });

  it('не-конфликтная ошибка сохраняет повтор, успех сбрасывает', async () => {
    const getTable = vi.fn().mockResolvedValue(detailOne);
    registerCardTableApi({ getTable } as unknown as ICardTableApi);
    const onUpdated = vi.fn();
    const mutation = useCardTableMutation(onUpdated);
    const action = vi
      .fn()
      .mockRejectedValueOnce(new ActionFailure('CARD_INVALID', 'Плохо', { field: 'count' }))
      .mockResolvedValueOnce(detailTwo);

    await mutation.run(1, action);
    expect(mutation.conflict.value).toBe(false);
    expect(mutation.canRetry.value).toBe(true);
    expect(getTable).not.toHaveBeenCalled();

    mutation.retry();
    await vi.waitFor(() => expect(onUpdated).toHaveBeenCalledWith(detailTwo));
    expect(action).toHaveBeenCalledTimes(2);
    expect(mutation.canRetry.value).toBe(false);
    expect(mutation.error.value).toBeNull();
  });

  it('clearError сбрасывает ошибку и повтор', async () => {
    const getTable = vi.fn().mockResolvedValue(detailOne);
    registerCardTableApi({ getTable } as unknown as ICardTableApi);
    const mutation = useCardTableMutation(vi.fn());
    await mutation.run(1, vi.fn().mockRejectedValue(new ActionFailure('CARD_INVALID', 'Плохо', { field: 'count' })));
    expect(mutation.canRetry.value).toBe(true);
    mutation.clearError();
    expect(mutation.error.value).toBeNull();
    expect(mutation.canRetry.value).toBe(false);
  });

  it('CARD_CONFLICT использует общий refresh-callback и не повторяет команду', async () => {
    const getTable = vi.fn();
    registerCardTableApi({ getTable } as unknown as ICardTableApi);
    const onUpdated = vi.fn();
    const refresh = vi.fn().mockResolvedValue(detailTwo);
    const mutation = useCardTableMutation(onUpdated, refresh);
    const action = vi
      .fn()
      .mockRejectedValue(new ActionFailure('CARD_CONFLICT', 'Конфликт', { expectedVersion: 4, actualVersion: 5 }));

    await mutation.run(1, action);
    expect(refresh).toHaveBeenCalledTimes(1);
    expect(getTable).not.toHaveBeenCalled();
    expect(onUpdated).toHaveBeenCalledWith(detailTwo);
    expect(mutation.canRetry.value).toBe(false);
    expect(mutation.conflict.value).toBe(true);
  });

  it('ошибка refresh не скрывает конфликт; внешняя версия сбрасывает pending', async () => {
    const { ref, nextTick } = await import('vue');
    registerCardTableApi({ getTable: vi.fn() } as unknown as ICardTableApi);
    const version = ref(1);
    const mutation = useCardTableMutation(
      vi.fn(),
      vi.fn().mockRejectedValue(new Error('snapshot failed')),
      () => version.value,
    );
    await mutation.run(
      1,
      vi
        .fn()
        .mockRejectedValue(new ActionFailure('CARD_CONFLICT', 'Конфликт', { expectedVersion: 1, actualVersion: 2 })),
    );
    expect(mutation.conflict.value).toBe(true);
    expect(mutation.error.value).toBe('Конфликт');

    await mutation.run(1, vi.fn().mockRejectedValue(new ActionFailure('CARD_INVALID', 'Плохо', { field: 'count' })));
    expect(mutation.canRetry.value).toBe(true);
    version.value = 2;
    await nextTick();
    expect(mutation.canRetry.value).toBe(false);
  });

  it('все компонентные вызовы useCardTableMutation передают текущую версию detail', () => {
    const sources = import.meta.glob('../../Component/**/*.vue', {
      query: '?raw',
      import: 'default',
      eager: true,
    }) as Record<string, string>;
    const mutationUsers = Object.entries(sources).filter(([, source]) => source.includes('useCardTableMutation('));
    expect(mutationUsers.length).toBeGreaterThanOrEqual(8);
    for (const [path, source] of mutationUsers) {
      expect(source, path).toContain('() => props.detail.table.version');
    }
  });
});
