import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';
import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';

let attached: BestiaryPackAttachment[] = [];

/** Сбрасывает подключённые паки мока. */
export function resetMockGameBestiaryPacks(): void {
  attached = [];
}

/** Подключает вариацию пака в моке. */
export async function attachBestiaryPack(
  gameId: number,
  variationId: number,
  _signal?: AbortSignal,
): Promise<BestiaryPackAttachment> {
  const existing = attached.find((item) => item.gameId === gameId && item.id === variationId);
  if (existing) return existing;

  const entry: BestiaryPackAttachment = {
    gameId,
    id: variationId,
    packId: 1,
    packCode: 'bandits',
    packName: 'Разбойники',
    packScope: 'shared',
    packActive: true,
    spaceId: 3,
    spaceCode: 'SRD',
    revision: 2,
    sourceVariationId: null,
    active: true,
    canWrite: true,
  };
  attached.push(entry);

  return entry;
}

/** Имитирует отказ подключения из-за другой ревизии (для тестов UI). */
export async function mockAttachRevisionMismatch(revision: number): Promise<void> {
  throw new GameApiError('BESTIARY_REVISION_MISMATCH', 'Вариация под другую ревизию', {
    variationSpaceId: 3,
    variationRevision: revision,
    gameSpaceId: 3,
    gameRevision: 2,
  });
}

/** Отключает вариацию пака в моке. */
export async function detachBestiaryPack(gameId: number, variationId: number): Promise<void> {
  attached = attached.filter((item) => !(item.gameId === gameId && item.id === variationId));
}

/** Возвращает подключённые вариации мока. */
export async function getBestiaryPacks(gameId: number): Promise<BestiaryPackAttachment[]> {
  return attached.filter((item) => item.gameId === gameId);
}
