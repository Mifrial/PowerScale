import { GameApiError } from '@/modules/Roleplay/Game/Service/GameApiError';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameNpcRef } from '@/modules/Roleplay/Game/Dto/GameNpcRef';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcFolderListResult } from '@/modules/Roleplay/Game/Dto/GameNpcFolderListResult';
import type { GameNpcFolderCountFilter } from '@/modules/Roleplay/Game/Dto/GameNpcFolderCountFilter';
import type { GameNpcListQuery } from '@/modules/Roleplay/Game/Dto/GameNpcListQuery';
import type { MoveGameNpcToFolderData } from '@/modules/Roleplay/Game/Dto/MoveGameNpcToFolderData';
import type { ReorderGameNpcData } from '@/modules/Roleplay/Game/Dto/ReorderGameNpcData';
import type { GameNpcListResult } from '@/modules/Roleplay/Game/Dto/GameNpcListResult';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';
import type { GameNpcTag } from '@/modules/Roleplay/Game/Dto/GameNpcTag';
import type { CreateNpcData } from '@/modules/Roleplay/Game/Dto/CreateNpcData';
import type { UpdateNpcData } from '@/modules/Roleplay/Game/Dto/UpdateNpcData';
import type { NpcMassTranslateBatch } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateBatch';
import type { NpcMassTranslateSkip } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateSkip';
import type { NpcTranslationDocument, NpcTranslationPreview } from '@/modules/Roleplay/Game/Dto/NpcTranslationPreview';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameModerationAction } from '@/modules/Roleplay/Game/Enum/GameModerationAction';
import type { User } from '@/modules/Core/User/Dto/User';
import type { SheetAccessContext } from '@/modules/Roleplay/Character/Interface/SheetAccessContext';
import { getCurrentUserId } from '@/modules/Core/Auth/Mock/mockAuth';
import { users as realUsers } from '@/modules/Core/User/Mock/mockUsers';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';
import { sheetAccessService } from '@/modules/Roleplay/Character/init';
import { SHEET_VISIBLE_SECTIONS } from '@/modules/Roleplay/Character/Constant/Sheet/SHEET_SECTIONS';
import { ColorPaletteService } from '@/modules/Core/UI/Service/ColorPaletteService';
import { needsNpcMigration } from '@/modules/Roleplay/Game/Utils/npcRevision';
import { fetchGame } from '@/modules/Roleplay/Game/Mock/mockGames';
import { EXTRAS_NPC_FOLDER } from '@/modules/Roleplay/Game/Constant/NpcFolder/EXTRAS_NPC_FOLDER';

const delay = (ms = 100) => new Promise((r) => setTimeout(r, ms));
const tagPalette = new ColorPaletteService();
/** Повтор ключа возвращает ту же пачку, не создавая строки второй раз. */
const spawnByIdempotencyKey = new Map<string, SpawnBestiaryResult>();
/** Словарь цветов `(gameId, code)` — один код в игре имеет один цвет у всех NPC. */
const tagColorByGame = new Map<string, string>();
/** Дерево папок по игре: мок хранит те же контракты, что game_npc_folder. */
const npcFoldersByGame = new Map<number, GameNpcFolder[]>();
/** Стартовые папки демо-игры. */
const demoNpcFolders: GameNpcFolder[] = [
  { code: 'town', name: 'Город', description: '', parentCode: '', sortOrder: 0, icon: '' },
  { code: 'tavern', name: 'Трактир', description: '', parentCode: 'town', sortOrder: 0, icon: '' },
  { code: 'ruins', name: 'Руины', description: '', parentCode: '', sortOrder: 1, icon: '' },
];
/** Стартовое распределение демо-НПС по папкам. */
const demoNpcFoldersById: Record<number, string> = { 1: 'tavern', 2: 'tavern', 3: 'ruins' };

function tagKey(gameId: number, code: string): string {
  return `${gameId}:${code.toLocaleLowerCase()}`;
}

function usedColorsOfGame(gameId: number): string[] {
  const prefix = `${gameId}:`;

  return [...tagColorByGame.entries()].filter(([key]) => key.startsWith(prefix)).map(([, color]) => color);
}

function npcTag(gameId: number, label: string, color?: string): GameNpcTag {
  const code = label.trim().toLocaleLowerCase();
  const key = tagKey(gameId, code);
  if (!tagColorByGame.has(key)) {
    tagColorByGame.set(key, color ?? tagPalette.pickFreeColor(usedColorsOfGame(gameId)));
  }

  return { code, label, color: tagColorByGame.get(key) ?? '#000000' };
}

/** Входные DTO несут метки — переводим их в объекты тегов с цветом из словаря игры. */
function tagsOfLabels(gameId: number, labels: readonly string[]): GameNpcTag[] {
  return labels
    .map((label) => label.trim())
    .filter(Boolean)
    .map((label) => npcTag(gameId, label));
}

function userName(userId: number): string {
  const user = realUsers.find((u) => u.id === userId);

  return user ? [user.name, user.surname].filter(Boolean).join(' ') || user.login : 'Неизвестно';
}

// НПС игр (ТР §8). Инварианты: gameId — из mockGames, proposedBy — из mockUsers.
// `visibility.sections` — настройка видимости для игроков; version — полный лист (Н2), на Н1 null.
export const gameNpcs: GameNpc[] = [
  {
    id: 1,
    gameId: 1,
    name: 'Старый Бородач',
    shortDescription: 'Трактирщик на перекрёстке дорог, знает все сплетни округи.',
    fullDescription: null,
    tags: [npcTag(1, 'Торговец', '#42B883'), npcTag(1, 'Информатор', '#3B82F6')],
    version: null,
    actualVersion: 1,
    status: 'active',
    proposedBy: null,
    visibility: [{ audience: 'all', sections: ['shortDescription'] }],
    updatedAt: '2026-07-15T10:00:00',
  },
  {
    id: 2,
    gameId: 1,
    name: 'Капитан Ворон',
    shortDescription: 'Главарь наёмников, ищет отряд для дела в руинах.',
    fullDescription: 'Бывший капитан гвардии, знает вход в старую цитадель.',
    tags: [npcTag(1, 'Наёмник', '#E05260'), npcTag(1, 'Антагонист', '#F59E0B')],
    // Лист на ревизии 6 (игра 1 — actual v12): «Ночное зрение» выведено ≥ 8 — демо перевода НПС.
    version: {
      name: 'Капитан Ворон',
      shortDescription: 'Главарь наёмников, ищет отряд для дела в руинах.',
      fullDescription: 'Бывший капитан гвардии, знает вход в старую цитадель.',
      spaceCode: 'actual',
      rulesRevision: 6,
      raceRuleCode: null,
      characteristics: [],
      resources: [],
      abilities: [{ ruleCode: 'night-vision', level: 1 }],
      points: { osSpent: 0, olSpent: 0, olTotal: 0, orSpent: 0, orTotal: null },
      money: 0,
      ageYears: null,
      inventory: [],
      states: [],
      senses: [],
    },
    actualVersion: 1,
    status: 'active',
    proposedBy: null,
    visibility: [],
    updatedAt: '2026-07-20T14:00:00',
  },
  {
    id: 3,
    gameId: 1,
    name: 'Призрак Цитадели',
    shortDescription: 'Тень в развалинах, которую видели стражи.',
    fullDescription: null,
    tags: [npcTag(1, 'Нежить', '#8B5CF6'), npcTag(1, 'Загадка', '#14B8A6')],
    version: null,
    actualVersion: 1,
    status: 'proposed',
    proposedBy: { userId: 1, userName: 'Иван Петров' },
    visibility: [{ audience: 'all', sections: ['shortDescription'] }],
    updatedAt: '2026-08-12T18:00:00',
  },
  {
    id: 4,
    gameId: 1,
    name: 'Осведомитель',
    shortDescription: 'Нервный человечек, знающий цену информации.',
    fullDescription: null,
    tags: [npcTag(1, 'Информатор', '#3B82F6')],
    version: null,
    actualVersion: 1,
    status: 'active',
    proposedBy: null,
    visibility: [{ audience: [1], sections: ['shortDescription', 'fullDescription'] }],
    updatedAt: '2026-07-22T09:00:00',
  },
  {
    id: 5,
    gameId: 2,
    name: 'Профессор Шторм',
    shortDescription: 'Декан факультета стихий, скрытный и язвительный.',
    fullDescription: 'Держит в подвале лабораторию, куда не пускает студентов.',
    tags: [npcTag(2, 'Маг', '#6366F1'), npcTag(2, 'Союзник', '#84CC16')],
    version: null,
    actualVersion: 1,
    status: 'active',
    proposedBy: null,
    visibility: [{ audience: 'all', sections: ['shortDescription', 'fullDescription'] }],
    updatedAt: '2026-07-10T11:00:00',
  },
];

for (const npc of gameNpcs) npc.folderCode = demoNpcFoldersById[npc.id] ?? '';

let nextNpcId = Math.max(0, ...gameNpcs.map((npc) => npc.id)) + 1;

function foldersOfGame(gameId: number): GameNpcFolder[] {
  const existing = npcFoldersByGame.get(gameId);
  if (existing) return existing;
  const folders = gameId === 1 ? demoNpcFolders.map((folder) => ({ ...folder })) : [];
  npcFoldersByGame.set(gameId, folders);

  return folders;
}

export async function fetchNpcFolders(
  gameId: number,
  withCounts = false,
  filter: GameNpcFolderCountFilter = {},
  _signal?: AbortSignal,
): Promise<GameNpcFolderListResult> {
  await delay(80);
  const counts = new Map<string, number>();
  if (withCounts) {
    const normalizedQuery = filter.query?.trim().toLocaleLowerCase() ?? '';
    const selectedCodes = (filter.tags ?? []).map((tag) => tag.trim().toLocaleLowerCase()).filter(Boolean);
    for (const npc of gameNpcs) {
      if (npc.gameId !== gameId || !isVisibleToCurrentUser(npc)) continue;
      const codes = npc.tags.map((tag) => tag.code.toLocaleLowerCase());
      if (!selectedCodes.every((code) => codes.includes(code))) continue;
      if (
        normalizedQuery &&
        ![npc.name, npc.shortDescription ?? '', ...npc.tags.flatMap((tag) => [tag.label, tag.code])].some((value) =>
          value.toLocaleLowerCase().includes(normalizedQuery),
        )
      ) {
        continue;
      }
      const code = npc.folderCode ?? '';
      counts.set(code, (counts.get(code) ?? 0) + 1);
    }
  }

  return {
    folders: foldersOfGame(gameId).map((folder) => ({
      ...folder,
      ...(withCounts ? { count: counts.get(folder.code) ?? 0 } : {}),
    })),
  };
}

export async function saveNpcFolders(gameId: number, folders: GameNpcFolder[], _signal?: AbortSignal): Promise<void> {
  await delay(120);
  const known = new Set(folders.map((folder) => folder.code));
  npcFoldersByGame.set(
    gameId,
    folders.map((folder) => ({ ...folder })),
  );
  for (const npc of gameNpcs) {
    if (npc.gameId === gameId && npc.folderCode && !known.has(npc.folderCode)) npc.folderCode = '';
  }
}

export async function moveNpcToFolder(
  gameId: number,
  data: MoveGameNpcToFolderData,
  _signal?: AbortSignal,
): Promise<{ npcId: number; folderCode: string; actualVersion: number }> {
  await delay(120);
  if (data.folderCode !== '' && !foldersOfGame(gameId).some((folder) => folder.code === data.folderCode)) {
    throw new Error('Папка не найдена');
  }
  const npc = gameNpcs.find((entry) => entry.id === data.npcId && entry.gameId === gameId);
  if (!npc) throw new Error('НПС не найден');
  if (npc.actualVersion !== data.expectedNpcActualVersion) throw new Error('Конфликт версии НПС');
  if ((npc.folderCode ?? '') === data.folderCode) {
    return { npcId: npc.id, folderCode: data.folderCode, actualVersion: npc.actualVersion };
  }
  npc.folderCode = data.folderCode;
  npc.actualVersion++;

  return { npcId: npc.id, folderCode: data.folderCode, actualVersion: npc.actualVersion };
}

export async function reorderNpc(
  gameId: number,
  data: ReorderGameNpcData,
  _signal?: AbortSignal,
): Promise<{ positions: { npcId: number; sortOrder: number }[] }> {
  await delay(120);
  const rows = gameNpcs
    .filter((npc) => npc.gameId === gameId && (npc.folderCode ?? '') === data.folderCode)
    .slice()
    .sort((left, right) => (left.sortOrder ?? 0) - (right.sortOrder ?? 0) || left.id - right.id);
  const source = rows.find((npc) => npc.id === data.npcId);
  if (!source) throw new Error('НПС не найден');
  const rest = rows.filter((npc) => npc.id !== data.npcId);
  const targetIndex = data.targetNpcId === null ? rest.length : rest.findIndex((npc) => npc.id === data.targetNpcId);
  const insertAt = targetIndex < 0 ? rest.length : targetIndex + (data.placement === 'after' ? 1 : 0);
  rest.splice(insertAt, 0, source);
  rest.forEach((npc, index) => {
    npc.sortOrder = index;
  });

  return { positions: rest.map((npc) => ({ npcId: npc.id, sortOrder: npc.sortOrder ?? 0 })) };
}

export async function fetchNpcs(gameId: number, _signal?: AbortSignal, npcIds?: readonly number[]): Promise<GameNpc[]> {
  await delay(150);
  const requestedIds = npcIds ? new Set(npcIds) : null;

  return gameNpcs.filter((npc) => npc.gameId === gameId && (requestedIds === null || requestedIds.has(npc.id)));
}

/**
 * Возвращает ограниченную страницу кандидатов-НПС после применения eligibility-фильтра.
 */
export async function fetchNpcCandidatePage(
  gameId: number,
  query: string | undefined,
  offset: number,
  limit: number,
  includeNpc: (npc: GameNpc) => boolean,
): Promise<{ items: GameNpc[]; nextOffset: number | null }> {
  await delay(150);
  const normalizedQuery = query?.trim().toLocaleLowerCase() ?? '';
  const filtered = gameNpcs
    .filter((npc) => {
      if (npc.gameId !== gameId || !includeNpc(npc)) return false;

      return (
        normalizedQuery.length === 0 ||
        [npc.name, npc.shortDescription ?? '', ...npc.tags.flatMap((tag) => [tag.label, tag.code])].some((value) =>
          value.toLocaleLowerCase().includes(normalizedQuery),
        )
      );
    })
    .sort((left, right) => {
      const nameOrder = left.name.localeCompare(right.name, 'ru');

      return nameOrder !== 0 ? nameOrder : left.id - right.id;
    });
  const pageOffset = Number.isInteger(offset) && offset >= 0 ? offset : 0;
  const pageLimit = Math.min(Math.max(limit, 1), 50);
  const items = filtered.slice(pageOffset, pageOffset + pageLimit);
  const nextOffset = pageOffset + items.length < filtered.length ? pageOffset + items.length : null;

  return { items, nextOffset };
}

export async function fetchNpcList(query: GameNpcListQuery, _signal?: AbortSignal): Promise<GameNpcListResult> {
  await delay(150);
  const normalizedQuery = query.query?.trim().toLocaleLowerCase() ?? '';
  const selectedCodes = (query.tags ?? []).map((tag) => tag.trim().toLocaleLowerCase()).filter(Boolean);
  const folderCodes = query.folderCodes ?? [];
  const filtered = gameNpcs.filter((npc) => {
    if (npc.gameId !== query.gameId) return false;
    if (!isVisibleToCurrentUser(npc)) return false;
    if (folderCodes.length > 0 && !folderCodes.includes(npc.folderCode ?? '')) return false;
    const codes = npc.tags.map((tag) => tag.code.toLocaleLowerCase());
    if (!selectedCodes.every((code) => codes.includes(code))) return false;
    if (
      normalizedQuery &&
      ![npc.name, npc.shortDescription ?? '', ...npc.tags.flatMap((tag) => [tag.label, tag.code])].some((value) =>
        value.toLocaleLowerCase().includes(normalizedQuery),
      )
    ) {
      return false;
    }

    return true;
  });
  const cursor = query.cursor ? Number(query.cursor) : 0;
  const after = Number.isInteger(cursor) && cursor >= 0 ? cursor : 0;
  const limit = Math.min(Math.max(query.limit ?? 50, 1), 200);
  const page = filtered.filter((npc) => npc.id > after).slice(0, limit);
  const lastId = page.at(-1)?.id ?? after;
  const hasMore = filtered.some((npc) => npc.id > lastId);
  const result: GameNpcListResult = {
    items: page.map((npc) => ({
      id: npc.id,
      name: npc.name,
      actualVersion: npc.actualVersion,
      tags: npc.tags,
      rulesRevision: npc.version?.rulesRevision ?? null,
      spaceCode: npc.version?.spaceCode ?? null,
      batchId: npc.batchId ?? null,
      creatureId: npc.creatureId ?? null,
      folderCode: npc.folderCode ?? '',
      sortOrder: npc.sortOrder ?? 0,
    })),
    nextCursor: hasMore ? String(lastId) : null,
  };
  if (query.withFacets) {
    const byCode = new Map<string, GameNpcTag>();
    for (const npc of gameNpcs) {
      if (npc.gameId !== query.gameId) continue;
      for (const tag of npc.tags) byCode.set(tag.code, tag);
    }
    result.facets = {
      tags: [...byCode.values()].sort((left, right) => left.code.localeCompare(right.code, 'ru')),
    };
  }

  return result;
}

export async function fetchNpc(gameId: number, npcId: number, _signal?: AbortSignal): Promise<GameNpc> {
  await delay(100);
  const npc = gameNpcs.find((entry) => entry.id === npcId && entry.gameId === gameId);
  if (!npc) throw new Error('НПС не найден');

  return visibleNpcProjection(npc);
}

export async function findNpc(npcId: number, _signal?: AbortSignal): Promise<GameNpcRef> {
  await delay(100);
  const npc = gameNpcs.find((entry) => entry.id === npcId);
  if (!npc || !isVisibleToCurrentUser(npc)) throw new Error('НПС не найден');

  return { id: npc.id, gameId: npc.gameId, name: npc.name };
}

function currentUser(): User | null {
  return realUsers.find((user) => user.id === getCurrentUserId()) ?? null;
}

function isVisibleToCurrentUser(npc: GameNpc): boolean {
  const user = currentUser();
  if (!user) return false;

  return sheetAccessService.canSeeSheet(user, npc.visibility, npcContext(user, npc));
}

function visibleNpcProjection(npc: GameNpc): GameNpc {
  const user = currentUser();
  if (!user || !isVisibleToCurrentUser(npc)) throw new Error('НПС недоступен');

  const visibleSections = sheetAccessService.visibleSheetSections(user, npc.visibility, npcContext(user, npc));
  const projection = cloneData(npc);
  if (!visibleSections.includes('shortDescription')) projection.shortDescription = null;
  if (!visibleSections.includes('fullDescription')) projection.fullDescription = null;
  if (!SHEET_VISIBLE_SECTIONS.every((section) => visibleSections.includes(section))) projection.version = null;
  projection.visibility = safeVisibility(npc, user);

  return projection;
}

function safeVisibility(npc: GameNpc, user: User | null): GameNpc['visibility'] {
  if (!user) return [];
  const visibleSections = sheetAccessService.visibleSheetSections(user, npc.visibility, npcContext(user, npc));
  if (SHEET_VISIBLE_SECTIONS.every((section) => visibleSections.includes(section))) {
    return cloneData(npc.visibility);
  }

  return [{ audience: 'all', sections: visibleSections }];
}

function npcContext(user: User, npc: GameNpc): SheetAccessContext {
  return { user, ownerId: null, characterId: npc.id, gameId: npc.gameId };
}

export function getStoredNpcVersion(npcId: number): GameNpc['version'] {
  const npc = gameNpcs.find((entry) => entry.id === npcId);
  if (!npc) throw new Error('НПС не найден');

  return cloneData(npc.version);
}

export function initializeNpcRuntimeVersion(npcId: number, version: NonNullable<GameNpc['version']>): GameNpc {
  const index = gameNpcs.findIndex((entry) => entry.id === npcId);
  if (index === -1) throw new Error('НПС не найден');
  if (gameNpcs[index].version !== null) return cloneData(gameNpcs[index]);

  gameNpcs[index].version = cloneData(version);
  gameNpcs[index].updatedAt = new Date().toISOString();

  return cloneData(gameNpcs[index]);
}

export function captureNpcRuntimeState(npcId: number): GameNpc {
  const npc = gameNpcs.find((entry) => entry.id === npcId);
  if (!npc) throw new Error('НПС не найден');

  return cloneData(npc);
}

export function restoreNpcRuntimeState(npcId: number, snapshot: GameNpc): void {
  const index = gameNpcs.findIndex((entry) => entry.id === npcId);
  if (index === -1) throw new Error('НПС не найден');

  gameNpcs[index] = cloneData(snapshot);
}

export function replaceNpcRuntimeVersion(
  npcId: number,
  version: NonNullable<GameNpc['version']>,
  expectedActualVersion: number,
): GameNpc {
  const index = gameNpcs.findIndex((entry) => entry.id === npcId);
  if (index === -1) throw new Error('НПС не найден');
  if (gameNpcs[index].actualVersion !== expectedActualVersion) {
    throw new Error('Актуальное состояние НПС уже изменилось');
  }

  Object.assign(gameNpcs[index], {
    version: cloneData(version),
    actualVersion: expectedActualVersion + 1,
    updatedAt: new Date().toISOString(),
  });

  return cloneData(gameNpcs[index]);
}

function buildNpc(gameId: number, data: CreateNpcData, status: GameNpc['status']): GameNpc {
  return {
    id: nextNpcId++,
    gameId,
    name: data.name,
    shortDescription: data.shortDescription,
    fullDescription: data.fullDescription,
    tags: tagsOfLabels(gameId, data.tags),
    version: null,
    actualVersion: 1,
    status,
    proposedBy: null,
    visibility: data.visibility.map((rule) => ({ audience: rule.audience, sections: [...rule.sections] })),
    updatedAt: new Date().toISOString(),
    folderCode: data.folderCode ?? '',
  };
}

/** Создание НПС ведущим (status 'active'). */
export async function createNpc(gameId: number, data: CreateNpcData, _signal?: AbortSignal): Promise<GameNpc> {
  await delay(200);
  const npc = buildNpc(gameId, data, 'active');
  gameNpcs.push(npc);

  return { ...npc };
}

/** Спавн пачки существ: результат фиксируется по ключу, как game_command в PHP. */
export async function spawnBestiary(
  gameId: number,
  data: SpawnBestiaryData,
  _signal?: AbortSignal,
): Promise<SpawnBestiaryResult> {
  await delay(200);
  const key = `${gameId}:${data.idempotencyKey}`;
  const stored = spawnByIdempotencyKey.get(key);
  if (stored) return { ...stored, npcIds: [...stored.npcIds] };
  if (data.count < 1 || data.count > 50) throw new Error('Неверное число экземпляров');
  if (data.variationId !== undefined && data.variationId % 3 === 2 && data.acknowledgeLoss !== true) {
    throw new GameApiError('GAME_BESTIARY_MIGRATION_CONFLICT', 'Материализация потеряет элементы ревизии', {
      creatureId: data.creatureId,
      changes: ['Способность «Удар»: было → отсутствует в ревизии игры'],
      problems: [],
      fromSpaceId: 3,
      fromRevision: 1,
    });
  }

  const folders = foldersOfGame(gameId);
  if (!folders.some((folder) => folder.code === EXTRAS_NPC_FOLDER.code)) {
    const sortOrder = folders.reduce((max, folder) => Math.max(max, folder.sortOrder + 1), 0);
    folders.push({
      code: EXTRAS_NPC_FOLDER.code,
      name: EXTRAS_NPC_FOLDER.name,
      description: '',
      parentCode: '',
      sortOrder,
      icon: '',
    });
  }

  const batchId = nextNpcId + 1000;
  const npcIds: number[] = [];
  for (let index = 0; index < data.count; index++) {
    const name = data.names[index] ?? `Существо #${index + 1}`;
    const npc = buildNpc(
      gameId,
      {
        name,
        shortDescription: null,
        fullDescription: null,
        tags: [],
        visibility: [{ audience: 'all', sections: ['shortDescription'] }],
      },
      'active',
    );
    npc.batchId = batchId;
    npc.creatureId = data.creatureId;
    npc.folderCode = EXTRAS_NPC_FOLDER.code;
    gameNpcs.push(npc);
    npcIds.push(npc.id);
  }

  const result: SpawnBestiaryResult = {
    npcIds,
    creatureId: data.creatureId,
    batchId,
    ...(data.variationId === undefined
      ? {}
      : {
          migration: {
            applied: true,
            fromSpaceId: 3,
            fromRevision: 1,
            changes: data.acknowledgeLoss === true ? ['Способность «Удар»: было → отсутствует в ревизии игры'] : [],
            problems: [],
          },
        }),
  };
  spawnByIdempotencyKey.set(key, result);

  return { ...result, npcIds: [...result.npcIds] };
}

/** Предложение НПС игроком (status 'proposed', proposedBy — текущий пользователь). */
export async function proposeNpc(gameId: number, data: CreateNpcData, _signal?: AbortSignal): Promise<GameNpc> {
  await delay(200);
  const userId = getCurrentUserId();
  const npc: GameNpc = {
    ...buildNpc(gameId, data, 'proposed'),
    proposedBy: { userId, userName: userName(userId) },
  };
  gameNpcs.push(npc);

  return { ...npc };
}

/** Редактирование НПС ведущим: имя, описания, теги, видимость, полный лист (version). */
export async function updateNpc(npcId: number, data: UpdateNpcData, _signal?: AbortSignal): Promise<GameNpc> {
  await delay(200);
  const idx = gameNpcs.findIndex((npc) => npc.id === npcId);
  if (idx === -1) throw new Error('НПС не найден');
  if (gameNpcs[idx].actualVersion !== data.expectedNpcActualVersion) {
    throw new Error('НПС изменился, повторите сохранение');
  }
  gameNpcs[idx] = {
    ...gameNpcs[idx],
    name: data.name,
    shortDescription: data.shortDescription,
    fullDescription: data.fullDescription,
    tags: tagsOfLabels(gameNpcs[idx].gameId, data.tags),
    visibility: data.visibility.map((rule) => ({ audience: rule.audience, sections: [...rule.sections] })),
    version: data.version,
    actualVersion: gameNpcs[idx].actualVersion + 1,
    updatedAt: new Date().toISOString(),
  };

  return { ...gameNpcs[idx] };
}

/** Модерация предложенного НПС: approve → active; reject → предложение удаляется. */
export async function moderateNpc(
  npcId: number,
  action: GameModerationAction,
  _signal?: AbortSignal,
): Promise<GameNpc> {
  await delay(200);
  const idx = gameNpcs.findIndex((npc) => npc.id === npcId);
  if (idx === -1) throw new Error('НПС не найден');
  if (action === 'approve') {
    gameNpcs[idx] = {
      ...gameNpcs[idx],
      status: 'active',
      proposedBy: null,
      actualVersion: gameNpcs[idx].actualVersion + 1,
      updatedAt: new Date().toISOString(),
    };

    return { ...gameNpcs[idx] };
  }
  const removed = gameNpcs[idx];
  gameNpcs.splice(idx, 1);

  return { ...removed };
}

export async function deleteNpc(npcId: number, _signal?: AbortSignal): Promise<void> {
  await delay(200);
  const idx = gameNpcs.findIndex((npc) => npc.id === npcId);
  if (idx === -1) throw new Error('НПС не найден');
  gameNpcs.splice(idx, 1);
}

/** Пакетная смена цветов существующих тегов игры: новый цвет виден у всех NPC сразу. */
export async function setNpcTagColors(
  gameId: number,
  colors: { code: string; color: string }[],
  _signal?: AbortSignal,
): Promise<void> {
  await delay(100);
  const byCode = new Map(colors.map((entry) => [entry.code.toLocaleLowerCase(), entry.color.toUpperCase()]));
  for (const npc of gameNpcs) {
    if (npc.gameId !== gameId) continue;
    npc.tags = npc.tags.map((tag) => {
      const color = byCode.get(tag.code.toLocaleLowerCase());
      if (!color) return tag;
      tagColorByGame.set(tagKey(gameId, tag.code), color);

      return { ...tag, color };
    });
  }
}

/** Упрощённый contract-only перевод мока: плоский version без choices/sheet. */
function mockTranslateOne(
  npc: GameNpc,
  game: { rulesRevision: number; spaceCode: string },
): 'translated' | 'unchanged' | 'changed' {
  const version = npc.version;
  if (!version || !needsNpcMigration(npc, game)) return 'unchanged';
  if (version.rulesRevision === 6 && version.abilities.some((ability) => ability.ruleCode === 'night-vision')) {
    return 'changed';
  }

  npc.version = cloneData({ ...version, rulesRevision: game.rulesRevision, spaceCode: game.spaceCode });
  npc.actualVersion += 1;

  return 'translated';
}

/** Снимок листа в формате PHP-документа — для структурированного сравнения до/после. */
function previewDocumentOf(version: CharacterVersion): NpcTranslationDocument {
  return {
    choices: {},
    sheet: {
      characteristics: version.characteristics.map((characteristic) => ({
        characteristicCode: characteristic.ruleCode,
        base: characteristic.base,
        value: characteristic.value ?? characteristic.base,
        delta: characteristic.delta ?? 0,
        modifiers: characteristic.modifiers.map((modifier) => ({
          sourceRuleCode: modifier.sourceRuleCode,
          delta: modifier.delta,
        })),
      })),
      resources: version.resources.map((resource) => ({
        ruleCode: resource.ruleCode,
        current: resource.current,
        base: resource.base,
        bonuses: resource.bonuses.map((bonus) => ({
          sourceRuleCode: bonus.sourceRuleCode,
          delta: bonus.delta,
        })),
      })),
      states: version.states,
    },
  };
}

/** Безопасный предпросмотр перевода: демо-причина для изменённого листа. */
export async function previewTranslation(npcId: number): Promise<NpcTranslationPreview> {
  await delay(50);
  const npc = gameNpcs.find((candidate) => candidate.id === npcId);
  if (!npc?.version || !needsNpcMigration(npc, { rulesRevision: 12, spaceCode: 'actual' })) {
    const document = npc?.version ? previewDocumentOf(npc.version) : null;

    return { kind: 'unchanged', problems: [], changes: [], before: document, after: document };
  }
  const changed = npc.version.rulesRevision === 6 && npc.version.abilities.some((a) => a.ruleCode === 'night-vision');
  const before = previewDocumentOf(npc.version);
  const after = previewDocumentOf(npc.version);
  if (changed) {
    const first = (after.sheet.characteristics as Record<string, unknown>[])[0];
    if (first) {
      first.modifiers = [];
      first.delta = 0;
    }
  }

  return {
    kind: 'ok',
    problems: [],
    changes: changed ? ['sheet: демо-расхождение производного листа'] : [],
    before,
    after,
  };
}

/** Один батч массового перевода: курсор и счётчики по правилам контракта. */
export async function translateNpcs(
  gameId: number,
  cursorNpcId: number,
  limit: number,
  _signal?: AbortSignal,
): Promise<NpcMassTranslateBatch> {
  await delay(50);
  const detail = await fetchGame(gameId);
  const game = { rulesRevision: detail.game.rulesRevision, spaceCode: detail.game.spaceCode };
  const page = gameNpcs.filter((npc) => npc.gameId === gameId && npc.id > cursorNpcId).slice(0, limit);
  const last = page[page.length - 1];
  const counts = { translated: 0, unchanged: 0, changed: 0 };
  const skipped: NpcMassTranslateSkip[] = [];
  for (const npc of page) {
    const outcome = mockTranslateOne(npc, game);
    counts[outcome]++;
    if (outcome === 'changed') {
      skipped.push({
        npcId: npc.id,
        name: npc.name,
        reason: 'content_changed',
        details: ['sheet: демо-расхождение производного листа'],
      });
    }
  }

  return {
    processed: page.length,
    ...counts,
    total: gameNpcs.filter((npc) => npc.gameId === gameId).length,
    nextCursorNpcId: last?.id ?? cursorNpcId,
    done: page.length < limit,
    skipped,
  };
}
