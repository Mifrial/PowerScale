import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { FileRecord } from '@/modules/Core/File/Dto/FileRecord';
import { getFileApi } from '@/modules/Core/File/init';
import { mockFileApi } from '@/modules/Core/File/Mock/mockFileApi';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { TypeSchema } from '@/modules/Cards/Card/Dto/TypeSchema';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import type { ICardSetsApi } from '@/modules/Cards/CardSet/Interface/ICardSetsApi';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardDefinitionCreateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionCreateRequest';
import type { CardDefinitionPage } from '@/modules/Cards/CardSet/Dto/CardDefinitionPage';
import type { CardDefinitionQuery } from '@/modules/Cards/CardSet/Dto/CardDefinitionQuery';
import type { CardDefinitionUpdateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionUpdateRequest';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardSet } from '@/modules/Cards/CardSet/Dto/CardSet';
import type { CardSetCreateRequest } from '@/modules/Cards/CardSet/Dto/CardSetCreateRequest';
import type { CardSetPage } from '@/modules/Cards/CardSet/Dto/CardSetPage';
import type { CardSetQuery } from '@/modules/Cards/CardSet/Dto/CardSetQuery';
import type { CardSetUpdateRequest } from '@/modules/Cards/CardSet/Dto/CardSetUpdateRequest';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import { cardSetStore } from '@/modules/Cards/CardSet/Mock/cardSetStore';
import { cardDefinitionFormService } from '@/modules/Cards/CardSet/Service/Instance/cardDefinitionFormService';
import { cardImageDisplayService } from '@/modules/Cards/CardSet/Service/Instance/cardImageDisplayService';

const MOCK_USER_ID = 1;

/** Сбрасывает мок наборов и карт. */
export function resetMockCardSetApi(): void {
  cardSetStore.reset();
}

function nowUnix(): number {
  return Math.floor(Date.now() / 1000);
}

function requireActiveSet(setId: number): CardSet {
  const set = cardSetStore.getSetById(setId);
  if (!set || !set.active) throw new ActionFailure('CARD_NOT_FOUND', 'Набор карт не найден');

  return set;
}

function requireOwnedSet(set: CardSet): void {
  if (set.ownerId !== MOCK_USER_ID) throw new ActionFailure('CARD_SET_DENIED', 'Набор принадлежит другому');
}

function validateSetName(name: string): string {
  const trimmed = name.trim();
  if (trimmed === '' || trimmed.length > CardDefinitionLimits.nameMax) {
    throw new ActionFailure('CARD_INVALID', 'Некорректное название набора');
  }

  return trimmed;
}

function requireActiveManifest(ruleset: string): RuleSetManifest {
  const record = rulesetStore.getByCode(ruleset);
  if (!record) throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
  if (!record.active) throw new ActionFailure('CARD_INVALID', 'Система правил выключена');

  return record.manifest;
}

async function requireOwnedActiveFile(fileId: number, field: string): Promise<void> {
  let record: FileRecord;
  try {
    record = await getFileApi().get(fileId);
  } catch {
    throw new ActionFailure('CARD_INVALID', 'Файл изображения не найден', { field });
  }

  if (record.ownerId !== MOCK_USER_ID || record.isArchived) {
    throw new ActionFailure('CARD_INVALID', 'Файл изображения недоступен', { field });
  }
}

function imageFieldCodes(manifest: RuleSetManifest, types: string[], allowedInactiveTypes: string[] = []): string[] {
  try {
    const schema = getTypeSchemaService().resolve(manifest, types, allowedInactiveTypes);

    return schema.fields.filter((field) => field.type === 'image').map((field) => field.code);
  } catch {
    return [];
  }
}

async function validateCreatedFiles(
  manifest: RuleSetManifest,
  form: CardDefinition['form'],
  types: string[],
  fields: Record<string, unknown>,
  imageId: number | null,
): Promise<void> {
  if (imageId !== null) await requireOwnedActiveFile(imageId, 'imageId');
  if (form !== 'typed') return;
  for (const fieldCode of imageFieldCodes(manifest, types)) {
    const value = fields[fieldCode];
    if (typeof value === 'number') await requireOwnedActiveFile(value, `fields.${fieldCode}`);
  }
}

async function validateChangedFiles(
  manifest: RuleSetManifest,
  definition: CardDefinition,
  payload: CardDefinitionUpdateRequest,
): Promise<void> {
  if (payload.imageId !== null && payload.imageId !== definition.imageId) {
    await requireOwnedActiveFile(payload.imageId, 'imageId');
  }

  if (payload.form !== 'typed') return;
  for (const fieldCode of imageFieldCodes(manifest, payload.types, definition.types)) {
    const value = payload.fields[fieldCode];
    if (typeof value !== 'number' || value === definition.fields[fieldCode]) continue;
    await requireOwnedActiveFile(value, `fields.${fieldCode}`);
  }
}

function mergeStaleFields(
  definition: CardDefinition,
  payload: CardDefinitionUpdateRequest,
  manifest: RuleSetManifest,
): Record<string, JsonValue> {
  const merged: Record<string, JsonValue> = {};
  if (payload.form === 'typed') {
    try {
      const schema = getTypeSchemaService().resolve(manifest, payload.types, definition.types);
      const activeCodes = new Set(schema.fields.map((field) => field.code));
      for (const [code, value] of Object.entries(definition.fields)) {
        if (!activeCodes.has(code)) merged[code] = value;
      }
    } catch {
      // Схема уже проверена формой; расхождение не должно терять stale-ключи.
    }
  }

  return { ...merged, ...(payload.fields as Record<string, JsonValue>) };
}

function firstError(errors: Record<string, string>): { field: string; message: string } {
  const field = Object.keys(errors)[0] ?? 'form';

  return { field, message: errors[field] ?? 'Некорректные данные карты' };
}

function checkOwnershipAndActive(set: CardSet, definition?: CardDefinition): void {
  requireOwnedSet(set);
  if (!set.active) throw new ActionFailure('CARD_INVALID', 'Набор выключен');
  if (definition && !definition.active) throw new ActionFailure('CARD_INVALID', 'Карта выключена');
}

function referencesFile(definition: CardDefinition, manifest: RuleSetManifest, fileId: number): boolean {
  if (definition.imageId === fileId) return true;
  if (definition.form === 'image') return false;
  try {
    const schema = getTypeSchemaService().resolve(manifest, definition.types, definition.types);
    for (const field of schema.fields) {
      if (field.type === 'image' && definition.fields[field.code] === fileId) return true;
    }
  } catch {
    return false;
  }

  return false;
}

function findSummaryForFile(definition: CardDefinition, fileId: number): CardFileSummary | null {
  if (definition.image?.id === fileId) return definition.image;
  for (const summary of Object.values(definition.files ?? {})) {
    if (summary.id === fileId) return summary;
  }

  return null;
}

function sameInactiveShape(
  definition: CardDefinition,
  request: CardDefinitionUpdateRequest,
  manifest: RuleSetManifest,
): boolean {
  if (request.form !== definition.form || request.imageId !== definition.imageId) return false;
  if (
    JSON.stringify(cardImageDisplayService.normalize(request.imageDisplay)) !==
    JSON.stringify(cardImageDisplayService.normalize(definition.imageDisplay))
  ) {
    return false;
  }
  if (
    JSON.stringify(request.startingCards ?? []) !== JSON.stringify(definition.startingCards ?? []) ||
    JSON.stringify(request.startingCounters ?? []) !== JSON.stringify(definition.startingCounters ?? []) ||
    JSON.stringify(request.requiredCards ?? []) !== JSON.stringify(definition.requiredCards ?? []) ||
    (request.deckable ?? true) !== (definition.deckable ?? true)
  ) {
    return false;
  }
  if (request.types.length !== definition.types.length) return false;
  if (request.types.some((code, index) => code !== definition.types[index])) return false;
  const result = cardDefinitionFormService.validateUpdate(
    manifest,
    { ...request, name: definition.name },
    definition.types,
  );
  if (!result.payload) return false;
  let schema: TypeSchema;
  try {
    schema = getTypeSchemaService().resolve(manifest, definition.types, definition.types);
  } catch {
    return false;
  }

  for (const field of schema.fields) {
    const storedHas = Object.prototype.hasOwnProperty.call(definition.fields, field.code);
    const sentHas = Object.prototype.hasOwnProperty.call(result.payload.fields, field.code);
    const stored = definition.fields[field.code];
    const sent = result.payload.fields[field.code];
    if (!storedHas && !sentHas) continue;
    if (storedHas && sentHas && stored === sent) continue;
    if (fieldValueIsEmpty(field, stored) && (!sentHas || fieldValueIsEmpty(field, sent))) continue;

    return false;
  }

  return true;
}

function fieldValueIsEmpty(field: ManifestField, value: unknown): boolean {
  if (value === null || value === undefined) return true;
  if (field.type === 'tags') return !Array.isArray(value) || value.length === 0;
  if (field.type === 'image') return value === null;
  if (field.type === 'text' || field.type === 'html') return typeof value !== 'string' || value.trim() === '';

  return false;
}

export const mockCardSetApi: ICardSetsApi = {
  async findSets(query: CardSetQuery = {}, _signal?: AbortSignal): Promise<CardSetPage> {
    const limit = query.limit ?? CardDefinitionLimits.defaultPageLimit;
    const offset = query.offset ?? 0;
    const q = (query.q ?? '').trim().toLowerCase();
    const matched = cardSetStore.getSets().filter((set) => {
      if (!set.active) return false;
      if (query.ruleset && set.ruleset !== query.ruleset) return false;
      if (query.ownerId !== undefined && set.ownerId !== query.ownerId) return false;

      return q === '' || set.name.toLowerCase().includes(q);
    });

    return { items: structuredClone(matched.slice(offset, offset + limit)), total: matched.length };
  },

  async getSet(setId: number, _signal?: AbortSignal): Promise<CardSet> {
    return structuredClone(requireActiveSet(setId));
  },

  async createSet(request: CardSetCreateRequest, _signal?: AbortSignal): Promise<CardSet> {
    const manifest = rulesetStore.getByCode(request.ruleset);
    if (!manifest || !manifest.active) throw new ActionFailure('CARD_INVALID', 'Система правил выключена');
    const set = cardSetStore.addSet({
      ownerId: MOCK_USER_ID,
      ruleset: request.ruleset,
      name: validateSetName(request.name),
      active: true,
    });

    return structuredClone(set);
  },

  async updateSet(request: CardSetUpdateRequest, _signal?: AbortSignal): Promise<CardSet> {
    const set = cardSetStore.getSetById(request.setId);
    if (!set) throw new ActionFailure('CARD_NOT_FOUND', 'Набор карт не найден');
    requireOwnedSet(set);
    if (!set.active) throw new ActionFailure('CARD_INVALID', 'Набор выключен');
    set.name = validateSetName(request.name);
    set.updatedAt = nowUnix();
    cardSetStore.saveSet(set);

    return structuredClone(set);
  },

  async deactivateSet(setId: number, _signal?: AbortSignal): Promise<void> {
    const set = cardSetStore.getSetById(setId);
    if (!set) throw new ActionFailure('CARD_NOT_FOUND', 'Набор карт не найден');
    requireOwnedSet(set);
    if (!set.active) return;
    set.active = false;
    set.updatedAt = nowUnix();
    cardSetStore.saveSet(set);
  },

  async findCards(query: CardDefinitionQuery = {}, _signal?: AbortSignal): Promise<CardDefinitionPage> {
    const activeIds = cardSetStore.getActiveSetIds();
    if (query.setId !== undefined) requireActiveSet(query.setId);
    const limit = query.limit ?? CardDefinitionLimits.defaultPageLimit;
    const offset = query.offset ?? 0;
    const q = (query.q ?? '').trim().toLowerCase();
    const matched = cardSetStore.getDefinitions().filter((definition) => {
      if (!definition.active || !activeIds.has(definition.setId)) return false;
      if (query.setId !== undefined && definition.setId !== query.setId) return false;
      if (query.form && definition.form !== query.form) return false;
      if (query.ruleset) {
        const set = cardSetStore.getSetById(definition.setId);
        if (!set || set.ruleset !== query.ruleset) return false;
      }

      return q === '' || definition.name.toLowerCase().includes(q);
    });
    const items: CardDefinition[] = [];
    for (const definition of matched.slice(offset, offset + limit)) {
      items.push(await cardSetStore.createDefinitionView(definition));
    }

    return { items, total: matched.length };
  },

  async getCard(id: number, _signal?: AbortSignal): Promise<CardDefinition> {
    const definition = cardSetStore.getDefinitionById(id);
    if (!definition || !definition.active || !cardSetStore.getActiveSetIds().has(definition.setId)) {
      throw new ActionFailure('CARD_NOT_FOUND', 'Карта не найдена');
    }

    return cardSetStore.createDefinitionView(definition);
  },

  async createCard(request: CardDefinitionCreateRequest, _signal?: AbortSignal): Promise<CardDefinition> {
    const set = requireActiveSet(request.setId);
    requireOwnedSet(set);
    const manifest = requireActiveManifest(set.ruleset);
    const result = cardDefinitionFormService.validateCreate(manifest, request);
    if (!result.payload) {
      const error = firstError(result.errors);
      throw new ActionFailure('CARD_INVALID', error.message, { field: error.field });
    }

    await validateCreatedFiles(
      manifest,
      result.payload.form,
      result.payload.types,
      result.payload.fields,
      result.payload.imageId,
    );
    const definition = cardSetStore.addDefinition({
      setId: set.id,
      ruleset: set.ruleset,
      form: result.payload.form,
      types: result.payload.types,
      name: result.payload.name,
      fields: result.payload.fields,
      imageId: result.payload.imageId,
      imageDisplay: result.payload.imageDisplay,
      startingCards: result.payload.startingCards ?? [],
      startingCounters: result.payload.startingCounters ?? [],
      requiredCards: result.payload.requiredCards ?? [],
      deckable: result.payload.deckable ?? true,
      active: true,
      image: null,
      files: {},
    });
    const enriched = await cardSetStore.createDefinitionView(definition);

    return structuredClone(enriched);
  },

  async updateCard(request: CardDefinitionUpdateRequest, _signal?: AbortSignal): Promise<CardDefinition> {
    const definition = cardSetStore.getDefinitionById(request.id);
    if (!definition) throw new ActionFailure('CARD_NOT_FOUND', 'Карта не найдена');
    const set = cardSetStore.getSetById(definition.setId);
    if (!set) throw new ActionFailure('CARD_NOT_FOUND', 'Набор карт не найден');
    checkOwnershipAndActive(set, definition);
    const rulesetRecord = rulesetStore.getByCode(set.ruleset);
    if (!rulesetRecord) throw new ActionFailure('CARD_NOT_FOUND', 'Система правил не найдена');
    if (!rulesetRecord.active) {
      const unchanged = sameInactiveShape(definition, request, rulesetRecord.manifest);
      if (!unchanged) throw new ActionFailure('CARD_INVALID', 'Система правил выключена');
      definition.name = request.name.trim();
      definition.updatedAt = nowUnix();
      cardSetStore.saveDefinition(definition);

      return cardSetStore.createDefinitionView(definition);
    }

    const result = cardDefinitionFormService.validateUpdate(rulesetRecord.manifest, request, definition.types);
    if (!result.payload) {
      const error = firstError(result.errors);
      throw new ActionFailure('CARD_INVALID', error.message, { field: error.field });
    }

    await validateChangedFiles(rulesetRecord.manifest, definition, result.payload);
    definition.form = result.payload.form;
    definition.types = result.payload.types;
    definition.name = result.payload.name;
    definition.fields = mergeStaleFields(definition, result.payload, rulesetRecord.manifest);
    definition.imageId = result.payload.imageId;
    definition.imageDisplay = result.payload.imageDisplay;
    definition.startingCards = result.payload.startingCards ?? [];
    definition.startingCounters = result.payload.startingCounters ?? [];
    definition.requiredCards = result.payload.requiredCards ?? [];
    definition.deckable = result.payload.deckable ?? true;
    definition.updatedAt = nowUnix();
    definition.image = null;
    definition.files = {};
    const enriched = await cardSetStore.createDefinitionView(definition);
    cardSetStore.saveDefinition(enriched);

    return structuredClone(enriched);
  },

  async deactivateCard(id: number, _signal?: AbortSignal): Promise<void> {
    const definition = cardSetStore.getDefinitionById(id);
    if (!definition) throw new ActionFailure('CARD_NOT_FOUND', 'Карта не найдена');
    const set = cardSetStore.getSetById(definition.setId);
    if (!set) throw new ActionFailure('CARD_NOT_FOUND', 'Набор карт не найден');
    requireOwnedSet(set);
    if (!definition.active) return;
    definition.active = false;
    definition.updatedAt = nowUnix();
    cardSetStore.saveDefinition(definition);
  },

  getCardImageUrl(fileId: number): string {
    const activeIds = cardSetStore.getActiveSetIds();
    for (const definition of cardSetStore.getDefinitions()) {
      if (!definition.active || !activeIds.has(definition.setId)) continue;
      const set = cardSetStore.getSetById(definition.setId);
      const manifest = set ? rulesetStore.getByCode(set.ruleset)?.manifest : undefined;
      if (!manifest || !referencesFile(definition, manifest, fileId)) continue;
      const summary = findSummaryForFile(definition, fileId);
      if (summary) return mockFileApi.getViewUrl(summary.publicId);
    }

    return '';
  },
};
