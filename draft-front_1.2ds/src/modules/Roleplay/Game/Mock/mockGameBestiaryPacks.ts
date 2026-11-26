import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';
import { mockBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryPackApi';

let attached: BestiaryPackAttachment[] = [];

/** Сбрасывает подключённые наборы мока. */
export function resetMockGameBestiaryPacks(): void {
  attached = [];
}

/** Ищет вариацию среди наборов двух доступных областей. */
async function findVariation(
  variationId: number,
): Promise<{ pack: BestiaryPack; variation: BestiaryPackVariation } | null> {
  for (const scope of ['shared', 'personal'] as const) {
    const page = await mockBestiaryPackApi.findPackPage({ scope, limit: 100 });
    for (const pack of page.items) {
      const view = await mockBestiaryPackApi.getPack(pack.id);
      const variation = view.variations.find((item) => item.id === variationId);
      if (variation) return { pack: view.pack, variation };
    }
  }

  return null;
}

/** Подключает вариацию набора в моке. */
export async function attachBestiaryPack(
  gameId: number,
  variationId: number,
  _signal?: AbortSignal,
): Promise<BestiaryPackAttachment> {
  const existing = attached.find((item) => item.gameId === gameId && item.id === variationId);
  if (existing) return existing;

  const found = await findVariation(variationId);
  if (found === null) throw new Error('Variation was not found');

  const entry: BestiaryPackAttachment = {
    gameId,
    id: variationId,
    packId: found.pack.id,
    packCode: found.pack.code,
    packName: found.pack.name,
    packScope: found.variation.packScope,
    packActive: found.variation.packActive,
    spaceId: found.variation.spaceId,
    spaceCode: found.variation.spaceCode,
    revision: found.variation.revision,
    sourceVariationId: found.variation.sourceVariationId,
    active: found.variation.active,
    canWrite: found.variation.canWrite,
  };
  attached.push(entry);

  return { ...entry };
}

/** Отключает вариацию набора в моке. */
export async function detachBestiaryPack(gameId: number, variationId: number): Promise<void> {
  attached = attached.filter((item) => !(item.gameId === gameId && item.id === variationId));
}

/** Возвращает подключённые вариации мока. */
export async function getBestiaryPacks(gameId: number): Promise<BestiaryPackAttachment[]> {
  return attached.filter((item) => item.gameId === gameId).map((item) => ({ ...item }));
}
