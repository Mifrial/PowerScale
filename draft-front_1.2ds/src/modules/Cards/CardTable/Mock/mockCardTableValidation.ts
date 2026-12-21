import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { getFileApi } from '@/modules/Core/File/init';
import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardTableInfo } from '@/modules/Cards/CardTable/Dto/CardTableInfo';
import { cardSetStore } from '@/modules/Cards/CardSet/Mock/cardSetStore';
import { rulesetStore } from '@/modules/Cards/Card/Mock/rulesetStore';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';

function invalid(field: string, message: string): ActionFailure {
  return new ActionFailure('CARD_INVALID', message, { field });
}

function getDefinitionSchema(manifest: RuleSetManifest, definitionId: number | null) {
  if (definitionId === null) return [];
  const definition = cardSetStore.getDefinitionById(definitionId);
  if (!definition || definition.form !== 'typed') return [];
  try {
    return getTypeSchemaService().resolve(manifest, definition.types, definition.types).fields;
  } catch {
    return [];
  }
}

function normalizeCounterTypeCode(raw: string): string {
  const type = raw.trim();
  if (type === '' || type.length > CARD_TABLE_LIMITS.counterTypeMax) {
    throw invalid('type', 'Некорректный тип счётчика');
  }

  return type;
}

function normalizeTokenType(table: CardTableInfo, raw: string): string {
  const type = normalizeCounterTypeCode(raw);
  const record = rulesetStore.getByCode(table.ruleset);
  const tokenType = record?.manifest.tokenTypes.find((entry) => entry.code === type);
  if (!tokenType || tokenType.active === false) {
    throw invalid('type', 'Тип счётчика неактивен или неизвестен');
  }

  return type;
}

function normalizeCount(raw: unknown): number {
  if (typeof raw !== 'number' || !Number.isInteger(raw) || raw < 0 || raw > CARD_TABLE_LIMITS.maxCounterCount) {
    throw invalid('count', 'Некорректное число счётчика');
  }

  return raw;
}

function normalizeDelta(raw: unknown): number {
  if (
    typeof raw !== 'number' ||
    !Number.isInteger(raw) ||
    raw < -CARD_TABLE_LIMITS.maxCounterDelta ||
    raw > CARD_TABLE_LIMITS.maxCounterDelta
  ) {
    throw invalid('delta', 'Некорректная дельта счётчика');
  }

  return raw;
}

function normalizeRound(raw: unknown): number {
  if (typeof raw !== 'number' || !Number.isInteger(raw) || raw < 0 || raw > CARD_TABLE_LIMITS.maxRound) {
    throw invalid('round', 'Некорректный раунд');
  }

  return raw;
}

function normalizePhase(raw: string): string {
  const phase = raw.trim();
  if (phase.length > CARD_TABLE_LIMITS.phaseMax) {
    throw invalid('phase', 'Слишком длинная подпись фазы');
  }

  return phase;
}

function normalizeFieldCode(raw: unknown, path: string): string {
  if (typeof raw !== 'string') throw invalid(path, 'Некорректный код поля');
  const field = raw.trim();
  if (field === '' || field.length > CARD_TABLE_LIMITS.overrideFieldMax) {
    throw invalid(path, 'Некорректный код поля');
  }

  return field;
}

function normalizeUntil(raw: unknown, path: string): string {
  if (typeof raw !== 'string') throw invalid(path, 'Некорректный срок оверрайда');
  const until = raw.trim();
  if (until === '' || until.length > CARD_TABLE_LIMITS.overrideUntilMax) {
    throw invalid(path, 'Некорректный срок оверрайда');
  }

  return until;
}

function assertJsonSafe(value: unknown, path: string, depth: number): void {
  if (depth > CARD_TABLE_LIMITS.overrideValueMaxDepth) {
    throw invalid(path, 'Значение оверрайда слишком глубокое');
  }

  if (value === null || (typeof value === 'object' && value !== null && !Array.isArray(value))) {
    throw invalid(path, 'Значение оверрайда недопустимо');
  }

  if (typeof value === 'number' && !Number.isFinite(value)) {
    throw invalid(path, 'Число оверрайда должно быть конечным');
  }

  if (Array.isArray(value)) {
    value.forEach((child) => assertJsonSafe(child, path, depth + 1));
  }
}

function assertJsonBytes(value: unknown, path: string): void {
  let encoded: string;
  try {
    encoded = JSON.stringify(value);
  } catch {
    throw invalid(path, 'Значение оверрайда не сериализуется');
  }

  if (new TextEncoder().encode(encoded).length > CARD_TABLE_LIMITS.overrideValueMaxBytes) {
    throw invalid(path, 'Значение оверрайда слишком большое');
  }
}

function normalizeTypedValue(type: CardFieldType, value: unknown, path: string): OverrideValue {
  if (type === 'tokens') throw invalid(path, 'Фишки нельзя переопределять');
  if (type === 'text') {
    if (typeof value !== 'string' || value.length > CardDefinitionLimits.textMax) {
      throw invalid(path, 'Ожидается строка текста');
    }

    return value;
  }

  if (type === 'html') {
    if (typeof value !== 'string' || value.length > CardDefinitionLimits.htmlMax) {
      throw invalid(path, 'Ожидается строка HTML');
    }

    return value;
  }

  if (type === 'number') {
    if (typeof value !== 'number' || !Number.isFinite(value)) {
      throw invalid(path, 'Ожидается конечное число');
    }

    return value;
  }

  if (type === 'bool') {
    if (typeof value !== 'boolean') throw invalid(path, 'Ожидается булево значение');

    return value;
  }

  if (type === 'tags') {
    if (!Array.isArray(value)) throw invalid(path, 'Ожидается список признаков');
    const normalized: string[] = [];
    value.forEach((tag) => {
      if (typeof tag !== 'string') throw invalid(path, 'Признак должен быть строкой');
      const trimmed = tag.trim();
      if (trimmed === '') return;
      if (trimmed.length > CardDefinitionLimits.tagsMaxLength) {
        throw invalid(path, 'Слишком длинный признак');
      }

      if (!normalized.includes(trimmed)) normalized.push(trimmed);
    });
    if (normalized.length > CardDefinitionLimits.tagsMaxCount) {
      throw invalid(path, 'Слишком много признаков');
    }

    return normalized;
  }

  if (typeof value !== 'number' || !Number.isInteger(value) || value < 1) {
    throw invalid(path, 'Ожидается id файла');
  }

  return value;
}

async function validateOverride(
  table: CardTableInfo,
  manifest: RuleSetManifest,
  definitionId: number | null,
  isToken: boolean,
  fieldRaw: unknown,
  value: unknown,
  untilRaw: unknown,
  fieldPath = 'field',
  valuePath = 'value',
  untilPath = 'until',
): Promise<{ field: string; value: OverrideValue; until: string }> {
  const field = normalizeFieldCode(fieldRaw, fieldPath);
  const until = normalizeUntil(untilRaw, untilPath);
  if (field === CARD_TABLE_LIMITS.destroyMarkerField && isToken) {
    if (typeof value !== 'boolean') throw invalid(valuePath, 'Маркер должен быть булевым');

    return { field, value, until };
  }

  const schemaFields = getDefinitionSchema(manifest, definitionId);
  const manifestField = schemaFields.find((entry) => entry.code === field);
  if (!manifestField) throw invalid(fieldPath, 'Поле не описано активной схемой');
  assertJsonSafe(value, valuePath, 1);
  const normalized = normalizeTypedValue(manifestField.type, value, valuePath);
  assertJsonSafe(normalized, valuePath, 1);
  assertJsonBytes(normalized, valuePath);
  if (manifestField.type === 'image') {
    let active: boolean;
    try {
      const file = await getFileApi().get(normalized as number);
      active = !file.isArchived;
    } catch {
      active = false;
    }

    if (!active) throw invalid(valuePath, 'Файл неактивен или отсутствует');
  }

  return { field, value: normalized, until };
}

export const mockCardTableValidation = {
  normalizeTokenType,
  normalizeCounterTypeCode,
  normalizeCount,
  normalizeDelta,
  normalizeRound,
  normalizePhase,
  normalizeFieldCode,
  normalizeUntil,
  validateOverride,
  getDefinitionSchema,
};
