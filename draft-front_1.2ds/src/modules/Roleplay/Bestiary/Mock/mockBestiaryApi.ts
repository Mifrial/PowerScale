import type { BestiaryScope } from '@/modules/Roleplay/Bestiary/Enum/BestiaryScope';
import type { IBestiaryApi } from '@/modules/Roleplay/Bestiary/Interface/IBestiaryApi';
import type { BestiaryCopyRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyRequest';
import type { BestiaryCopyResult } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCopyResult';
import type { BestiaryCreateRequest } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreateRequest';
import type { BestiaryCreature } from '@/modules/Roleplay/Bestiary/Dto/BestiaryCreature';
import type { BestiaryPage } from '@/modules/Roleplay/Bestiary/Dto/BestiaryPage';
import type { BestiaryTag } from '@/modules/Roleplay/Bestiary/Dto/BestiaryTag';
import type { BestiaryQuery } from '@/modules/Roleplay/Bestiary/Dto/BestiaryQuery';
import { BestiaryApiError } from '@/modules/Roleplay/Bestiary/Dto/BestiaryApiError';
import { getCurrentUserId } from '@/modules/Core/Auth/Mock/mockAuth';
import { users } from '@/modules/Core/User/Mock/mockUsers';
import { gameDetails } from '@/modules/Roleplay/Game/Mock/mockGames';
import { abortableDelay } from '@/modules/Core/Engine/Mock/abortableDelay';

const SPACE_ID = 3;
const SPACE_CODE = 'world';
const REVISION = 2;

function normalizeTags(raw: string[] | undefined): BestiaryTag[] {
  const seen = new Set<string>();
  const tags: BestiaryTag[] = [];
  for (const value of raw ?? []) {
    const label = value.trim();
    const code = label.toLocaleLowerCase('ru').replace(/\s+/gu, ' ');
    if (!label || seen.has(code)) continue;
    seen.add(code);
    tags.push({ code, label });
  }

  return tags;
}

function version(
  choices: Record<string, unknown>,
  rulesRevision = REVISION,
  spaceId = SPACE_ID,
  spaceCode = SPACE_CODE,
): BestiaryCreature['version'] {
  return {
    choices: structuredClone(choices),
    sheet: {},
    spaceId,
    spaceCode,
    rulesRevision,
  };
}

const initialCatalog: BestiaryCreature[] = [
  {
    id: 1,
    name: 'Волк',
    scope: 'personal',
    ownerId: 1,
    gameId: null,
    baseRaceCode: 'wolf',
    sourceCreatureId: null,
    version: version({ raceCode: 'wolf' }),
    actualVersion: 1,
    tags: [{ code: 'хищник', label: 'Хищник' }],
  },
  {
    id: 2,
    name: 'Волк-мутант',
    scope: 'shared',
    ownerId: null,
    gameId: null,
    baseRaceCode: 'wolf',
    sourceCreatureId: 1,
    version: version({ raceCode: 'wolf', abilities: [{ code: 'bite', level: 1 }] }),
    actualVersion: 1,
    tags: [
      { code: 'хищник', label: 'Хищник' },
      { code: 'мутант', label: 'Мутант' },
    ],
  },
  {
    id: 3,
    name: 'Медведь',
    scope: 'shared',
    ownerId: null,
    gameId: null,
    baseRaceCode: 'bear',
    sourceCreatureId: null,
    version: version({ raceCode: 'bear' }),
    actualVersion: 1,
    tags: [],
  },
  {
    id: 4,
    name: 'Волк (Древний след)',
    scope: 'shared',
    ownerId: null,
    gameId: null,
    baseRaceCode: 'wolf',
    sourceCreatureId: 2,
    version: version({ raceCode: 'wolf' }, 3),
    actualVersion: 1,
    tags: [],
  },
];

let catalog: BestiaryCreature[] = structuredClone(initialCatalog);
let nextId = 100;

/** Сбрасывает мок бестиария к стартовому набору. */
export function resetMockBestiaryApi(): void {
  catalog = structuredClone(initialCatalog);
  nextId = 100;
}

function currentBypass(): boolean {
  return users.find((user) => user.id === getCurrentUserId())?.bypass === true;
}

function isGameEditor(gameId: number): boolean {
  const detail = gameDetails.find((entry) => entry.game.id === gameId);
  if (!detail) return false;
  if (detail.game.ownerId === getCurrentUserId()) return true;

  return detail.members.some(
    (member) => member.userId === getCurrentUserId() && (member.role === 'gm' || member.role === 'owner'),
  );
}

function canRead(creature: BestiaryCreature, gameId?: number): boolean {
  if (creature.scope === 'personal') return creature.ownerId === getCurrentUserId();
  if (creature.scope === 'game') {
    return gameId === creature.gameId && isGameEditor(creature.gameId ?? -1);
  }

  return true;
}

function canWrite(creature: BestiaryCreature): boolean {
  if (creature.scope === 'personal') return creature.ownerId === getCurrentUserId();
  if (creature.scope === 'shared') return currentBypass();

  return isGameEditor(creature.gameId ?? -1);
}

function assertCanCreate(scope: BestiaryScope, gameId?: number): void {
  if (scope === 'shared' && !currentBypass()) {
    throw new BestiaryApiError('BESTIARY_DENIED', 'Only a bypass actor can add shared creatures');
  }
  if (scope === 'game' && (gameId === undefined || !isGameEditor(gameId))) {
    throw new BestiaryApiError('BESTIARY_DENIED', 'Only a game editor can add game creatures');
  }
}

function findCreature(id: number): BestiaryCreature {
  const creature = catalog.find((entry) => entry.id === id);
  if (!creature) throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Creature was not found');

  return creature;
}

/** In-memory источник данных редактора существ. */
export const mockBestiaryApi: IBestiaryApi = {
  async create(request: BestiaryCreateRequest, signal?: AbortSignal): Promise<BestiaryCreature> {
    await abortableDelay(60, signal);
    assertCanCreate(request.scope, request.gameId);
    const source = request.sourceCreatureId === undefined ? null : findCreature(request.sourceCreatureId);
    if (source && !canRead(source, request.gameId)) {
      throw new BestiaryApiError('BESTIARY_DENIED', 'Source creature is not accessible');
    }

    const creature: BestiaryCreature = {
      id: nextId++,
      name: request.name,
      scope: request.scope,
      ownerId: request.scope === 'personal' ? getCurrentUserId() : null,
      gameId: request.scope === 'game' ? (request.gameId ?? null) : null,
      baseRaceCode: source?.baseRaceCode ?? request.baseRaceCode ?? null,
      sourceCreatureId: source?.id ?? null,
      version: version(
        source ? source.version.choices : request.choices,
        request.revision ?? REVISION,
        request.spaceId ?? SPACE_ID,
      ),
      actualVersion: 1,
      tags: normalizeTags(request.tags),
    };
    catalog = [creature, ...catalog];

    return creature;
  },

  async get(id: number, gameId?: number, signal?: AbortSignal): Promise<BestiaryCreature> {
    await abortableDelay(40, signal);
    const creature = findCreature(id);
    if (!canRead(creature, gameId)) {
      throw new BestiaryApiError('BESTIARY_DENIED', 'Creature is not accessible');
    }

    return creature;
  },

  async findPage(query: BestiaryQuery, signal?: AbortSignal): Promise<BestiaryPage> {
    await abortableDelay(60, signal);
    const matched = catalog
      .filter((creature) => creature.scope === query.scope)
      .filter((creature) => (query.scope === 'personal' ? creature.ownerId === getCurrentUserId() : true))
      .filter((creature) =>
        query.scope === 'game' ? creature.gameId === query.gameId && isGameEditor(query.gameId ?? -1) : true,
      )
      .filter((creature) => {
        const codes = (query.tags ?? []).map((tag) => tag.trim().toLocaleLowerCase('ru')).filter(Boolean);

        return codes.every((code) => creature.tags.some((tag) => tag.code === code));
      })
      .filter((creature) => {
        const search = query.query?.trim().toLocaleLowerCase('ru') ?? '';

        return search === '' || creature.name.toLocaleLowerCase('ru').includes(search);
      });
    const cursor = query.cursor ?? 0;
    const limit = query.limit ?? 20;

    return { items: matched.slice(cursor, cursor + limit), total: matched.length };
  },

  async update(
    id: number,
    expectedVersion: number,
    choices: Record<string, unknown>,
    tags?: string[],
    signal?: AbortSignal,
  ): Promise<BestiaryCreature> {
    await abortableDelay(60, signal);
    const creature = findCreature(id);
    if (!canWrite(creature)) throw new BestiaryApiError('BESTIARY_DENIED', 'Creature is not editable');
    if (creature.actualVersion !== expectedVersion) {
      throw new BestiaryApiError('BESTIARY_CONFLICT', 'Creature was changed concurrently');
    }

    const name = typeof choices.name === 'string' && choices.name.trim() ? choices.name.trim() : creature.name;
    const updated: BestiaryCreature = {
      ...creature,
      name,
      version: version(choices, creature.version.rulesRevision, creature.version.spaceId, creature.version.spaceCode),
      actualVersion: creature.actualVersion + 1,
      tags: tags === undefined ? creature.tags : normalizeTags(tags),
    };
    catalog = catalog.map((entry) => (entry.id === id ? updated : entry));

    return updated;
  },

  async copyTo(request: BestiaryCopyRequest, signal?: AbortSignal): Promise<BestiaryCopyResult> {
    await abortableDelay(60, signal);
    const source = findCreature(request.creatureId);
    if (!canRead(source, source.gameId ?? undefined)) {
      throw new BestiaryApiError('BESTIARY_DENIED', 'Source creature is not accessible');
    }
    assertCanCreate(request.targetScope, request.gameId);

    const detail =
      request.targetScope === 'game' ? gameDetails.find((entry) => entry.game.id === request.gameId) : undefined;
    if (request.targetScope === 'game' && !detail) {
      throw new BestiaryApiError('BESTIARY_NOT_FOUND', 'Game was not found');
    }
    const labels = detail
      ? {
          spaceId: detail.game.spaceId,
          spaceCode: detail.game.spaceCode,
          rulesRevision: detail.game.rulesRevision,
        }
      : {
          spaceId: request.targetSpaceId ?? source.version.spaceId,
          spaceCode: source.version.spaceCode,
          rulesRevision: request.targetRevision ?? source.version.rulesRevision,
        };
    const choices = structuredClone(request.choices ?? source.version.choices);
    // Два сценария мока: существо с маркером даёт конфликт, повтор с choices — успех.
    if (request.choices === undefined && source.version.choices.mockConflict === true) {
      return {
        creature: null,
        conflicts: [
          {
            code: 'MOCK_RULE_GONE',
            message: 'Правило отсутствует в целевой ревизии',
            path: 'abilities[0].code',
            stage: 'rules',
          },
        ],
        choices,
      };
    }

    const copy: BestiaryCreature = {
      ...structuredClone(source),
      id: nextId++,
      scope: request.targetScope,
      ownerId: request.targetScope === 'personal' ? getCurrentUserId() : null,
      gameId: request.targetScope === 'game' ? (request.gameId ?? null) : null,
      sourceCreatureId: source.id,
      version: { ...version(choices), ...labels },
      tags: [],
    };
    catalog = [copy, ...catalog];

    return { creature: copy, conflicts: [], choices };
  },

  async publish(id: number, targetScope: BestiaryScope, signal?: AbortSignal): Promise<BestiaryCreature> {
    await abortableDelay(60, signal);
    const source = findCreature(id);
    if (!canRead(source)) throw new BestiaryApiError('BESTIARY_DENIED', 'Source creature is not accessible');
    assertCanCreate(targetScope);

    const copy: BestiaryCreature = {
      ...structuredClone(source),
      id: nextId++,
      name: source.name,
      scope: targetScope,
      ownerId: targetScope === 'personal' ? (source.ownerId ?? getCurrentUserId()) : null,
      gameId: null,
      sourceCreatureId: source.id,
      tags: [],
    };
    catalog = [copy, ...catalog];

    return copy;
  },
};
