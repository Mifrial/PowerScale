import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { RuleSetRecord } from '@/modules/Cards/Card/Dto/RuleSetRecord';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import type { CardDeck } from '@/modules/Cards/CardDeck/Dto/CardDeck';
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
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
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
  const map = countsMap(right);

  return left.every((entry) => map.get(entry.definitionId) === entry.count);
}

function invalidEntry(index: number, field: 'definitionId' | 'count', message: string): ActionFailure {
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
    if (keys.some((key) => key !== 'definitionId' && key !== 'count') || keys.length !== 2) {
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

    if (seen.has(definitionId)) throw invalidEntry(index, 'definitionId', 'Карта указана дважды');
    seen.add(definitionId);
    parsed.push({ definitionId, count });
  });

  return parsed;
}

function validateAvailableEntries(deck: CardDeck, input: CardDeckEntryInput[]): void {
  const saved = new Map(deckEntries(deck.id).map((entry) => [entry.definitionId, entry.count]));
  input.forEach((entry, index) => {
    const definition = cardSetStore.getDefinitionById(entry.definitionId);
    if (!definition) throw invalidEntry(index, 'definitionId', 'Карта не найдена');
    const set = cardSetStore.getSetById(definition.setId);
    if (!set || set.ruleset !== deck.ruleset) {
      throw invalidEntry(index, 'definitionId', 'Набор из другой системы правил');
    }

    if (definition.active && set.active) return;
    if (!saved.has(entry.definitionId)) {
      throw invalidEntry(index, 'definitionId', 'Карта или набор выключены');
    }

    if (saved.get(entry.definitionId) !== entry.count) {
      throw invalidEntry(index, 'count', 'Нельзя менять количество выключенной карты');
    }
  });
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
    const storedInput = stored.map((entry) => ({ definitionId: entry.definitionId, count: entry.count }));
    const disabled = disabledTypeField(deck);
    if (disabled !== null) {
      if (!sameCounts(input, storedInput)) {
        throw new ActionFailure('CARD_INVALID', 'Тип колоды выключен', { field: disabled });
      }

      return buildDetail(deck);
    }

    validateAvailableEntries(deck, input);
    const inputMap = countsMap(input);
    const savedMap = countsMap(storedInput);
    const kept: CardDeckEntry[] = stored.filter((entry) => inputMap.has(entry.definitionId));
    const updatedKept = kept.map((entry) => ({
      deckId: deck.id,
      definitionId: entry.definitionId,
      count: inputMap.get(entry.definitionId) ?? entry.count,
    }));
    const added: CardDeckEntry[] = input
      .filter((entry) => !savedMap.has(entry.definitionId))
      .map((entry) => ({ deckId: deck.id, definitionId: entry.definitionId, count: entry.count }));
    cardDeckStore.replaceEntries([...entries().filter((entry) => entry.deckId !== deck.id), ...updatedKept, ...added]);

    return buildDetail(deck);
  },
};
