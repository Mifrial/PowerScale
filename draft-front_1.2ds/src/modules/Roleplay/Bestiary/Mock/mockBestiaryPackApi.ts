import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryPack } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPack';
import type { BestiaryPackCreateRequest } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreateRequest';
import type { BestiaryPackCreature } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreature';
import type { BestiaryPackCreatureQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackCreatureQuery';
import type { BestiaryPackPage } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackPage';
import type { BestiaryPackQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackQuery';
import type { BestiaryPackUpdateRequest } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackUpdateRequest';
import type { BestiaryVariationCandidateQuery } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryVariationCandidateQuery';
import type { BestiaryPackVariation } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackVariation';
import type { BestiaryPackView } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiaryPackView';
import type { BestiarySection } from '@/modules/Roleplay/Bestiary/Dto/Pack/BestiarySection';
import type { PackVariationCreationResult } from '@/modules/Roleplay/Bestiary/Dto/Pack/PackVariationCreationResult';
import type { IBestiaryPackApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPackApi';
import type { IBestiaryPackPickerApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryPackPickerApi';
import { BestiaryApiError } from '@/modules/Roleplay/Bestiary/Dto/BestiaryApiError';
import { mockBestiaryApi, resetMockBestiaryApi } from '@/modules/Roleplay/Bestiary/Mock/mockBestiaryApi';

interface MockState {
  packs: BestiaryPack[];
  sections: Map<number, BestiarySection[]>;
  variations: BestiaryPackVariation[];
  creatures: BestiaryPackCreature[];
  nextPackId: number;
  nextVariationId: number;
}

function initialState(): MockState {
  const pack: BestiaryPack = {
    id: 1,
    code: 'bandits',
    name: 'Разбойники',
    description: 'Подборка разбойников и стражников',
    icon: 'mdi-sword',
    scope: 'shared',
    ownerId: null,
    active: true,
    sortOrder: 0,
    canWrite: true,
  };
  const variations: BestiaryPackVariation[] = [
    {
      id: 10,
      packId: 1,
      packCode: 'bandits',
      packName: 'Разбойники',
      packScope: 'shared',
      packActive: true,
      spaceId: 3,
      spaceCode: 'SRD',
      spaceName: 'Мир правил',
      revision: 2,
      sourceVariationId: null,
      active: true,
      canWrite: true,
    },
    {
      id: 11,
      packId: 1,
      packCode: 'bandits',
      packName: 'Разбойники',
      packScope: 'shared',
      packActive: true,
      spaceId: 3,
      spaceCode: 'SRD',
      spaceName: 'Мир правил',
      revision: 3,
      sourceVariationId: 10,
      active: true,
      canWrite: true,
    },
  ];

  return {
    packs: [pack],
    sections: new Map([
      [
        1,
        [
          {
            id: 1,
            code: 'rank-and-file',
            name: 'Рядовые',
            description: '',
            parentCode: null,
            sortOrder: 0,
            icon: '',
          },
        ],
      ],
    ]),
    variations,
    creatures: [
      {
        id: 1,
        variationId: 10,
        creatureId: 2,
        sectionCode: 'rank-and-file',
        sortOrder: 0,
        creatureName: 'Волк-мутант',
      },
    ],
    nextPackId: 2,
    nextVariationId: 12,
  };
}

let state = initialState();

/** Сбрасывает мок паков к стартовому набору. */
export function resetMockBestiaryPackApi(): void {
  state = initialState();
  resetMockBestiaryApi();
}

/** In-memory источник данных редактора паков. */
export const mockBestiaryPackApi: IBestiaryPackApi & IBestiaryPackPickerApi = {
  async createPack(request: BestiaryPackCreateRequest): Promise<BestiaryPack> {
    const pack: BestiaryPack = {
      id: state.nextPackId++,
      ...request,
      ownerId: request.scope === 'personal' ? 1 : null,
      active: true,
      canWrite: true,
    };
    state.packs.push(pack);
    state.sections.set(pack.id, []);

    return pack;
  },

  async updatePack(request: BestiaryPackUpdateRequest): Promise<BestiaryPack> {
    const pack = state.packs.find((item) => item.id === request.packId);
    if (!pack) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Pack was not found');
    Object.assign(pack, {
      name: request.name,
      description: request.description,
      icon: request.icon,
      sortOrder: request.sortOrder,
    });

    return pack;
  },

  async setPackActive(packId: number, active: boolean): Promise<BestiaryPack> {
    const pack = state.packs.find((item) => item.id === packId);
    if (!pack) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Pack was not found');
    pack.active = active;

    return pack;
  },

  async getPack(packId: number): Promise<BestiaryPackView> {
    const pack = state.packs.find((item) => item.id === packId);
    if (!pack) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Pack was not found');

    return {
      pack,
      sections: state.sections.get(packId) ?? [],
      variations: state.variations.filter((item) => item.packId === packId),
      creatures: state.creatures.filter((item) =>
        state.variations.some((variation) => variation.packId === packId && variation.id === item.variationId),
      ),
    };
  },

  async findPackPage(query: BestiaryPackQuery): Promise<BestiaryPackPage> {
    const needle = (query.query ?? '').trim().toLocaleLowerCase();
    const items = state.packs.filter(
      (pack) =>
        pack.scope === query.scope &&
        pack.active &&
        (pack.name.toLocaleLowerCase().includes(needle) || pack.code.toLocaleLowerCase().includes(needle)),
    );

    return { items, total: items.length };
  },

  async savePackTree(packId: number, sections: BestiarySection[]): Promise<{ sections: BestiarySection[] }> {
    state.sections.set(packId, sections);

    return { sections };
  },

  async createVariation(
    packId: number,
    sourceVariationId: number | null,
    spaceId: number,
    revision: number,
  ): Promise<PackVariationCreationResult> {
    const source = sourceVariationId === null ? null : state.variations.find((v) => v.id === sourceVariationId);
    const variation: BestiaryPackVariation = {
      id: state.nextVariationId++,
      packId,
      packCode: source?.packCode ?? 'bandits',
      packName: source?.packName ?? 'Разбойники',
      packScope: source?.packScope ?? 'shared',
      packActive: true,
      spaceId,
      spaceCode: source?.spaceCode ?? 'SRD',
      spaceName: source?.spaceName ?? 'Мир правил',
      revision,
      sourceVariationId,
      active: true,
      canWrite: true,
    };
    state.variations.push(variation);

    return { variation };
  },

  async setVariationActive(variationId: number, active: boolean): Promise<BestiaryPackVariation> {
    const variation = state.variations.find((item) => item.id === variationId);
    if (!variation) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Variation was not found');
    variation.active = active;

    return variation;
  },

  async setCreature(
    variationId: number,
    creatureId: number,
    sectionCode: string | null,
    sortOrder: number,
  ): Promise<BestiaryPackCreature> {
    let creatureName = '';
    try {
      creatureName = (await mockBestiaryApi.get(creatureId)).name;
    } catch {
      // Существо вне каталога остаётся без подписи.
    }
    const entry: BestiaryPackCreature = {
      id: state.creatures.length + 1,
      variationId,
      creatureId,
      sectionCode,
      sortOrder,
      creatureName,
    };
    state.creatures.push(entry);

    return entry;
  },

  async moveCreature(
    variationId: number,
    creatureId: number,
    sectionCode: string | null,
  ): Promise<BestiaryPackCreature> {
    const entry = state.creatures.find((item) => item.variationId === variationId && item.creatureId === creatureId);
    if (!entry) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Pack creature was not found');
    if (entry.sectionCode === sectionCode) return entry;
    const maxSortOrder = state.creatures
      .filter((item) => item.variationId === variationId && item.sectionCode === sectionCode)
      .reduce((max, item) => Math.max(max, item.sortOrder), -1);
    entry.sectionCode = sectionCode;
    entry.sortOrder = maxSortOrder + 1;

    return entry;
  },

  async removeCreature(variationId: number, creatureId: number): Promise<void> {
    state.creatures = state.creatures.filter(
      (item) => !(item.variationId === variationId && item.creatureId === creatureId),
    );
  },

  async findForVariations(query: BestiaryPackCreatureQuery): Promise<BestiaryPage> {
    const variationIds = new Set(query.variationIds);
    const creatureIds = new Set(
      state.creatures.filter((item) => variationIds.has(item.variationId)).map((item) => item.creatureId),
    );
    const items = [...creatureIds].map((id, index) => ({
      id,
      name: `Существо ${id}`,
      scope: query.scope,
      ownerId: null,
      gameId: null,
      baseRaceCode: null,
      sourceCreatureId: null,
      version: {
        choices: {},
        sheet: {},
        spaceId: 3,
        spaceCode: 'SRD',
        rulesRevision: 2,
      },
      actualVersion: 1,
      tags: [],
      variationId: [...variationIds][index % variationIds.size],
    }));
    const filtered = items.filter((creature) => creature.name.includes(query.query ?? ''));

    return { items: filtered, total: filtered.length };
  },

  async findVariationCandidates(query: BestiaryVariationCandidateQuery): Promise<{ items: BestiaryCreature[] }> {
    const variation = state.variations.find((item) => item.id === query.variationId);
    if (!variation) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Variation was not found');
    const attached = new Set(
      state.creatures.filter((item) => item.variationId === variation.id).map((item) => item.creatureId),
    );
    const page = await mockBestiaryApi.findPage({
      scope: variation.packScope,
      query: query.query,
      tags: query.tags,
      limit: query.limit ?? 100,
    });
    const items = page.items.filter(
      (creature) =>
        creature.version.spaceId === variation.spaceId &&
        creature.version.rulesRevision === variation.revision &&
        !attached.has(creature.id),
    );

    return { items };
  },
};
