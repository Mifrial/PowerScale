import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
import type { CardDeckCandidateQuery } from '@/modules/Cards/CardDeck/Dto/CardDeckCandidateQuery';
import type { CardDeckCreateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckCreateRequest';
import type { CardDeckDetail } from '@/modules/Cards/CardDeck/Dto/CardDeckDetail';
import type { CardDeckEntriesUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckEntriesUpdateRequest';
import type { CardDeckEntry } from '@/modules/Cards/CardDeck/Dto/CardDeckEntry';
import type { CardDeckEntryInput } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryInput';
import type { CardDeckEntryView } from '@/modules/Cards/CardDeck/Dto/CardDeckEntryView';
import type { CardDeckPage } from '@/modules/Cards/CardDeck/Dto/CardDeckPage';
import type { CardDeckQuery } from '@/modules/Cards/CardDeck/Dto/CardDeckQuery';
import type { CardDeckUpdateRequest } from '@/modules/Cards/CardDeck/Dto/CardDeckUpdateRequest';
import type { ICardDecksApi } from '@/modules/Cards/CardDeck/Interface/ICardDecksApi';
import { cardDeckCompositionService } from '@/modules/Cards/CardDeck/Service/Instance/cardDeckCompositionService';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';
import { cardSetStore } from '@/modules/Cards/CardSet/Mock/cardSetStore';
import { cardDeckStore } from '@/modules/Cards/CardDeck/Mock/cardDeckStore';

const MOCK_USER_ID = 1;
const COUNT_MAX = 2147483647;

function decks(): CardDeck[] {
  return cardDeckStore.getDecks();
}

function entries(): CardDeckEntry[] {
  return cardDeckStore.getEntries();
}

/** Сбрасывает мок колод. */
export function resetMockCardDeckApi(): void {
  cardDeckStore.reset();
}

function nowUnix(): number {
  return Math.floor(Date.now() / 1000);
}

function requireDeck(deckId: number): CardDeck {
  const deck = decks().find((entry) => entry.id === deckId);
  if (!deck) throw new ActionFailure('CARD_NOT_FOUND', 'Колода не найдена');

  return deck;
}

function requireActiveDeck(deckId: number): CardDeck {
  const deck = requireDeck(deckId);
  if (!deck.active) throw new ActionFailure('CARD_NOT_FOUND', 'Колода не найдена');

  return deck;
}

function requireOwnedDeck(deck: CardDeck): void {
  if (deck.ownerId !== MOCK_USER_ID) throw new ActionFailure('CARD_DECK_DENIED', 'Колода принадлежит другому');
}

function validateDeckName(name: string): string {
  const trimmed = name.trim();
  if (trimmed === '' || trimmed.length > CardDefinitionLimits.nameMax) {
    throw new ActionFailure('CARD_INVALID', 'Некорректное название колоды', { field: 'name' });
  }

  return trimmed;
}

function requireDeckRecord(ruleset: string): RuleSetRecord {
  const record = rulesetStore.getByCode(ruleset);
  if (!record) throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');

  return record;
}

function validateCreateType(request: CardDeckCreateRequest): { ruleset: string; mode: string } {
  const ruleset = request.ruleset.trim();
  const record = requireDeckRecord(ruleset);
  if (!record.active) throw new ActionFailure('CARD_INVALID', 'Система правил выключена', { field: 'ruleset' });
  const mode = record.manifest.modes.find((entry) => entry.code === request.mode);
  if (!mode || mode.active === false) {
    throw new ActionFailure('CARD_INVALID', 'Режим выключен или отсутствует', { field: 'mode' });
  }

  return { ruleset, mode: request.mode };
}

function disabledTypeField(deck: CardDeck): 'ruleset' | 'mode' | null {
  const record = rulesetStore.getByCode(deck.ruleset);
  if (!record || !record.active) return 'ruleset';
  const mode = record.manifest.modes.find((entry) => entry.code === deck.mode);
  if (!mode || mode.active === false) return 'mode';

  return null;
}

function deckEntries(deckId: number): CardDeckEntry[] {
  return entries().filter((entry) => entry.deckId === deckId);
}

function countsMap(list: CardDeckEntryInput[]): Map<number, number> {
  return new Map(list.map((entry) => [entry.definitionId, entry.count]));
}

function sameCounts(left: CardDeckEntryInput[], right: CardDeckEntryInput[]): boolean {
  if (left.length !== right.length) return false;
  const map = new Map(right.map((entry) => [entry.definitionId, entry]));

  return left.every((entry) => {
    const other = map.get(entry.definitionId);

    return other?.count === entry.count && (other?.sectionCode ?? null) === (entry.sectionCode ?? null);
  });
}

function invalidEntry(index: number, field: 'definitionId' | 'count' | 'sectionCode', message: string): ActionFailure {
  return new ActionFailure('CARD_INVALID', message, { field: `entries.${index}.${field}` });
}

function parseEntries(raw: unknown): CardDeckEntryInput[] {
  if (!Array.isArray(raw)) throw new ActionFailure('CARD_INVALID', 'Состав должен быть списком', { field: 'entries' });
  const parsed: CardDeckEntryInput[] = [];
  const seen = new Set<number>();
  raw.forEach((element, index) => {
    if (typeof element !== 'object' || element === null || Array.isArray(element)) {
      throw invalidEntry(index, 'definitionId', 'Элемент состава должен быть объектом');
    }

    const map = element as Record<string, unknown>;
    const keys = Object.keys(map);
    if (
      keys.some((key) => key !== 'definitionId' && key !== 'count' && key !== 'sectionCode') ||
      !keys.includes('definitionId') ||
      !keys.includes('count')
    ) {
      throw invalidEntry(index, 'definitionId', 'Некорректные ключи записи состава');
    }

    const definitionId = map.definitionId;
    const count = map.count;
    if (typeof definitionId !== 'number' || !Number.isInteger(definitionId) || definitionId < 1) {
      throw invalidEntry(index, 'definitionId', 'Некорректный definitionId');
    }

    if (typeof count !== 'number' || !Number.isInteger(count) || count < 1 || count > COUNT_MAX) {
      throw invalidEntry(index, 'count', 'Некорректное количество');
    }

    let sectionCode: string | null = null;
    if (map.sectionCode !== undefined && map.sectionCode !== null) {
      if (typeof map.sectionCode !== 'string' || map.sectionCode.trim() === '' || map.sectionCode.length > 64) {
        throw new ActionFailure('CARD_INVALID', 'Некорректная секция колоды', {
          field: `entries.${index}.sectionCode`,
        });
      }
      sectionCode = map.sectionCode.trim();
    }

    if (seen.has(definitionId)) throw invalidEntry(index, 'definitionId', 'Карта указана дважды');
    seen.add(definitionId);
    parsed.push({ definitionId, count, sectionCode });
  });

  return parsed;
}

function validateAvailableEntries(deck: CardDeck, input: CardDeckEntryInput[]): void {
  const saved = new Map(deckEntries(deck.id).map((entry) => [entry.definitionId, entry.count]));
  const record = rulesetStore.getByCode(deck.ruleset);
  const mode = record?.manifest.modes.find((entry) => entry.code === deck.mode);
  const deckConfig = mode?.deck ?? null;
  const present = new Set(input.map((entry) => entry.definitionId));
  const sectionTotals = new Map<string, number>();
  input.forEach((entry, index) => {
    const definition = cardSetStore.getDefinitionById(entry.definitionId);
    if (!definition) throw invalidEntry(index, 'definitionId', 'Карта не найдена');
    const set = cardSetStore.getSetById(definition.setId);
    if (!set || set.ruleset !== deck.ruleset) {
      throw invalidEntry(index, 'definitionId', 'Набор из другой системы правил');
    }

    if (!definition.active || !set.active || definition.deckable === false) {
      if (!saved.has(entry.definitionId)) {
        throw invalidEntry(index, 'definitionId', 'Карта или набор выключены');
      }

      if (saved.get(entry.definitionId) !== entry.count) {
        throw invalidEntry(index, 'count', 'Нельзя менять количество выключенной карты');
      }

      return;
    }

    for (const requiredId of definition.requiredCards ?? []) {
      if (!present.has(requiredId)) {
        throw invalidEntry(index, 'definitionId', 'Карта требует другую карту в колоде');
      }
    }

    if (!deckConfig) return;
    const section = deckConfig.sections.find((item) => item.code === entry.sectionCode);
    if (!entry.sectionCode || !section) {
      throw invalidEntry(index, 'sectionCode', 'Секция колоды не найдена');
    }
    if (section.cardTypes.length > 0 && !definition.types.some((type) => section.cardTypes.includes(type))) {
      throw invalidEntry(index, 'definitionId', 'Карта не подходит к секции');
    }
    if (definition.types.some((type) => section.excludeCardTypes.includes(type))) {
      throw invalidEntry(index, 'definitionId', 'Тип карты исключён из секции');
    }
    for (const filter of section.fieldFilters) {
      const stored = definition.fields[filter.field];
      const matches =
        typeof stored === 'number' && typeof filter.value === 'number'
          ? stored === filter.value
          : stored === filter.value;
      if (!matches) throw invalidEntry(index, 'definitionId', 'Карта не подходит к фильтру секции');
    }
    if (entry.count > section.maxCopies) {
      throw invalidEntry(index, 'count', 'Слишком много копий в секции');
    }
    if (deckConfig.uniqueField && definition.fields[deckConfig.uniqueField] === true && entry.count > 1) {
      throw invalidEntry(index, 'count', 'Уникальную карту можно взять только один раз');
    }
    sectionTotals.set(section.code, (sectionTotals.get(section.code) ?? 0) + entry.count);
  });
  if (deckConfig) {
    for (const section of deckConfig.sections) {
      if ((sectionTotals.get(section.code) ?? 0) > section.max) {
        throw new ActionFailure('CARD_INVALID', 'Секция колоды переполнена', { field: 'entries' });
      }
    }
  }
}

function resolveCandidateContext(query: CardDeckCandidateQuery): {
  ruleset: string;
  section: ManifestDeckSection | null;
} {
  const ruleset = query.ruleset.trim();
  if (ruleset === '') throw new ActionFailure('CARD_INVALID', 'Система правил не указана', { field: 'ruleset' });
  const record = requireDeckRecord(ruleset);
  if (!record.active) throw new ActionFailure('CARD_INVALID', 'Система правил выключена', { field: 'ruleset' });
  const modeCode = query.mode.trim();
  if (modeCode === '') throw new ActionFailure('CARD_INVALID', 'Режим не указан', { field: 'mode' });
  const mode = record.manifest.modes.find((entry) => entry.code === modeCode);
  if (!mode || mode.active === false) {
    throw new ActionFailure('CARD_INVALID', 'Режим выключен или отсутствует', { field: 'mode' });
  }

  const sectionCode = (query.sectionCode ?? '').trim();
  if (!mode.deck) {
    if (sectionCode !== '') {
      throw new ActionFailure('CARD_INVALID', 'Секция колоды не найдена', { field: 'sectionCode' });
    }

    return { ruleset, section: null };
  }

  const section = mode.deck.sections.find((entry) => entry.code === sectionCode);
  if (!section) throw new ActionFailure('CARD_INVALID', 'Секция колоды не найдена', { field: 'sectionCode' });

  return { ruleset, section };
}

async function buildDetail(deck: CardDeck): Promise<CardDeckDetail> {
  const views: CardDeckEntryView[] = [];
  for (const entry of deckEntries(deck.id)) {
    const definition = cardSetStore.getDefinitionById(entry.definitionId);
    if (!definition) throw new ActionFailure('CARD_INVALID', 'Карта не найдена');
    const set = cardSetStore.getSetById(definition.setId);
    views.push({
      deckId: deck.id,
      definitionId: entry.definitionId,
      count: entry.count,
      sectionCode: entry.sectionCode ?? null,
      definition: await cardSetStore.createDefinitionView(definition),
      setName: set?.name ?? '',
      setActive: set?.active ?? false,
    });
  }

  return { deck: structuredClone(deck), entries: views };
}

export const mockCardDeckApi: ICardDecksApi = {
  async findDecks(query: CardDeckQuery = {}, _signal?: AbortSignal): Promise<CardDeckPage> {
    const limit = query.limit ?? CardDefinitionLimits.defaultPageLimit;
    const offset = query.offset ?? 0;
    if (limit < 1 || limit > CardDefinitionLimits.maxPageLimit || offset < 0) {
      throw new ActionFailure('CARD_INVALID', 'Некорректные границы страницы');
    }

    const search = (query.q ?? '').trim().toLowerCase();
    const matched = decks().filter((deck) => {
      if (!deck.active) return false;
      if (query.ruleset && deck.ruleset !== query.ruleset) return false;
      if (query.mode && deck.mode !== query.mode) return false;
      if (query.ownerId !== undefined && deck.ownerId !== query.ownerId) return false;

      return search === '' || deck.name.toLowerCase().includes(search);
    });

    return { items: structuredClone(matched.slice(offset, offset + limit)), total: matched.length };
  },

  async findCandidates(query: CardDeckCandidateQuery, _signal?: AbortSignal): Promise<CardDefinitionPage> {
    const context = resolveCandidateContext(query);
    const limit = query.limit ?? CardDefinitionLimits.defaultPageLimit;
    const offset = query.offset ?? 0;
    if (limit < 1 || limit > CardDefinitionLimits.maxPageLimit || offset < 0) {
      throw new ActionFailure('CARD_INVALID', 'Некорректные границы страницы');
    }

    const rawForm: unknown = query.form;
    if (rawForm !== undefined && rawForm !== 'typed' && rawForm !== 'image') {
      throw new ActionFailure('CARD_INVALID', 'Некорректная форма карты', { field: 'form' });
    }
    const form = rawForm as 'typed' | 'image' | undefined;

    const rawPresent: unknown = query.presentDefinitionIds ?? [];
    if (!Array.isArray(rawPresent)) {
      throw new ActionFailure('CARD_INVALID', 'Список присутствующих карт должен быть массивом', {
        field: 'presentDefinitionIds',
      });
    }
    const present = new Set<number>();
    for (const rawId of rawPresent as unknown[]) {
      if (typeof rawId !== 'number' || !Number.isInteger(rawId) || rawId < 1) {
        throw new ActionFailure('CARD_INVALID', 'Некорректный id присутствующей карты', {
          field: 'presentDefinitionIds',
        });
      }
      present.add(rawId);
    }

    if (query.setId !== undefined) {
      const set = cardSetStore.getSetById(query.setId);
      if (!set || !set.active) throw new ActionFailure('CARD_NOT_FOUND', 'Набор карт не найден');
    }

    const activeIds = cardSetStore.getActiveSetIds();
    const q = (query.q ?? '').trim().toLowerCase();
    const matched = cardSetStore.getDefinitions().filter((definition) => {
      if (!definition.active || !activeIds.has(definition.setId)) return false;
      const set = cardSetStore.getSetById(definition.setId);
      if (!set || set.ruleset !== context.ruleset) return false;
      if (query.setId !== undefined && definition.setId !== query.setId) return false;
      if (form !== undefined && definition.form !== form) return false;
      if (q !== '' && !definition.name.toLowerCase().includes(q)) return false;
      if (definition.deckable === false) return false;
      for (const requiredId of definition.requiredCards ?? []) {
        if (!present.has(requiredId)) return false;
      }

      return !context.section || cardDeckCompositionService.matchesSection(definition, context.section);
    });

    const items: CardDefinition[] = [];
    for (const definition of matched.slice(offset, offset + limit)) {
      items.push(await cardSetStore.createDefinitionView(definition));
    }

    return { items, total: matched.length };
  },

  async getDeck(id: number, _signal?: AbortSignal): Promise<CardDeckDetail> {
    return buildDetail(requireActiveDeck(id));
  },

  async createDeck(request: CardDeckCreateRequest, _signal?: AbortSignal): Promise<CardDeck> {
    const type = validateCreateType(request);
    const stamp = nowUnix();
    const deck: CardDeck = {
      id: cardDeckStore.nextDeckId(),
      ownerId: MOCK_USER_ID,
      ruleset: type.ruleset,
      mode: type.mode,
      name: validateDeckName(request.name),
      active: true,
      createdAt: stamp,
      updatedAt: stamp,
    };
    decks().push(deck);

    return structuredClone(deck);
  },

  async updateDeck(request: CardDeckUpdateRequest, _signal?: AbortSignal): Promise<CardDeck> {
    const deck = requireDeck(request.id);
    requireOwnedDeck(deck);
    if (!deck.active) throw new ActionFailure('CARD_INVALID', 'Колода выключена');
    deck.name = validateDeckName(request.name);
    deck.updatedAt = nowUnix();

    return structuredClone(deck);
  },

  async deactivateDeck(id: number, _signal?: AbortSignal): Promise<void> {
    const deck = requireDeck(id);
    requireOwnedDeck(deck);
    if (!deck.active) return;
    deck.active = false;
    deck.updatedAt = nowUnix();
  },

  async updateDeckEntries(request: CardDeckEntriesUpdateRequest, _signal?: AbortSignal): Promise<CardDeckDetail> {
    const deck = requireDeck(request.id);
    requireOwnedDeck(deck);
    if (!deck.active) throw new ActionFailure('CARD_INVALID', 'Колода выключена');
    const input = parseEntries(request.entries);
    const stored = deckEntries(deck.id);
    const storedInput = stored.map((entry) => ({
      definitionId: entry.definitionId,
      count: entry.count,
      sectionCode: entry.sectionCode ?? null,
    }));
    const disabled = disabledTypeField(deck);
    if (disabled !== null) {
      if (!sameCounts(input, storedInput)) {
        throw new ActionFailure('CARD_INVALID', 'Тип колоды выключен', { field: disabled });
      }

      return buildDetail(deck);
    }

    validateAvailableEntries(deck, input);
    const inputMap = new Map(input.map((entry) => [entry.definitionId, entry]));
    const savedMap = countsMap(storedInput);
    const kept: CardDeckEntry[] = stored.filter((entry) => inputMap.has(entry.definitionId));
    const updatedKept = kept.map((entry) => {
      const next = inputMap.get(entry.definitionId);

      return {
        deckId: deck.id,
        definitionId: entry.definitionId,
        count: next?.count ?? entry.count,
        sectionCode: next?.sectionCode ?? null,
      };
    });
    const added: CardDeckEntry[] = input
      .filter((entry) => !savedMap.has(entry.definitionId))
      .map((entry) => ({
        deckId: deck.id,
        definitionId: entry.definitionId,
        count: entry.count,
        sectionCode: entry.sectionCode ?? null,
      }));
    cardDeckStore.replaceEntries([...entries().filter((entry) => entry.deckId !== deck.id), ...updatedKept, ...added]);

    return buildDetail(deck);
  },
};
