import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { OverrideValue } from '@/modules/Cards/CardSet/Dto/OverrideValue';
import type { CardInstanceView } from '@/modules/Cards/CardTable/Dto/CardInstanceView';
import type { CardTableImageFallback } from '@/modules/Cards/CardTable/Dto/CardTableImageFallback';
import type { CardTableOverrideFieldOption } from '@/modules/Cards/CardTable/Dto/CardTableOverrideFieldOption';
import type { Override } from '@/modules/Cards/CardTable/Dto/Override';
import { CARD_TABLE_LIMITS } from '@/modules/Cards/CardTable/Constant/CardTableLimits';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

/**
 * Эффективное определение карты с оверрайдами и проверкой типов полей.
 */
export class CardTableOverrideService {
  /**
   * Применяет совместимые оверрайды к копии определения.
   *
   * @param definition Исходное определение.
   * @param overrides Оверрайды экземпляра.
   * @param manifest Манифест системы правил.
   */
  applyToDefinition(
    definition: CardDefinition | null,
    overrides: Override[],
    manifest?: RuleSetManifest,
  ): CardDefinition | null {
    if (definition === null) return null;
    const clone = cloneData(definition);
    if (clone.form !== 'typed') return clone;
    const fields = this.getSchemaFields(clone, manifest);
    overrides.forEach((override) => {
      if (override.field === CARD_TABLE_LIMITS.destroyMarkerField) return;
      const manifestField = fields.find((field) => field.code === override.field);
      const fieldType = manifestField?.type ?? this.inferFieldType(clone, override.field);
      if (!fieldType) return;
      const value = this.normalizeValue(clone, override.field, fieldType, override.value);
      if (value === null) return;
      clone.fields[override.field] = value;
      if (fieldType === 'image' && typeof value === 'number') {
        const summary = this.findImageSummary(clone, value);
        if (summary) {
          clone.files = { ...(clone.files ?? {}), [override.field]: summary };
        } else if (clone.files) {
          const files = { ...clone.files };
          delete files[override.field];
          clone.files = files;
        }
      }
    });

    return clone;
  }

  /**
   * Опции полей оверрайда из merged-схемы и маркера токена.
   *
   * @param card Экземпляр.
   * @param manifest Манифест.
   */
  getFieldOptions(card: CardInstanceView, manifest: RuleSetManifest): CardTableOverrideFieldOption[] {
    return this.getFieldOptionsForDefinition(card.definition, manifest, card.isToken);
  }

  /**
   * Опции полей определения для стартовых оверрайдов/диалога.
   *
   * @param definition Определение или null.
   * @param manifest Манифест.
   * @param isToken Добавить зарезервированный маркер токена.
   */
  getFieldOptionsForDefinition(
    definition: CardDefinition | null,
    manifest: RuleSetManifest,
    isToken = false,
  ): CardTableOverrideFieldOption[] {
    const options: CardTableOverrideFieldOption[] = [];
    if (definition && definition.form === 'typed') {
      try {
        const schema = getTypeSchemaService().resolve(manifest, definition.types, definition.types);
        schema.fields.forEach((field) => {
          if (field.type === 'tokens') return;
          options.push({ code: field.code, title: field.title, type: field.type, isMarker: false });
        });
      } catch {
        // Битые/устаревшие типы не ломают диалог — остаётся только маркер токена.
      }
    }

    if (isToken) {
      options.push({
        code: CARD_TABLE_LIMITS.destroyMarkerField,
        title: 'Уничтожить в конце хода',
        type: 'bool',
        isMarker: true,
      });
    }

    return options;
  }

  /**
   * Разбирает и нормализует значение поля из формы по CardFieldType.
   *
   * @param fieldType Тип поля.
   * @param rawValue Сырое значение формы (без null).
   */
  normalizeInputValue(fieldType: CardFieldType, rawValue: string | boolean | number): OverrideValue | null {
    if (rawValue === null || rawValue === undefined) return null;
    if (fieldType === 'tokens') return null;
    if (fieldType === 'bool') return typeof rawValue === 'boolean' ? rawValue : null;
    if (fieldType === 'text') {
      if (typeof rawValue !== 'string' || rawValue.length > CardDefinitionLimits.textMax) return null;

      return rawValue;
    }

    if (fieldType === 'html') {
      if (typeof rawValue !== 'string' || rawValue.length > CardDefinitionLimits.htmlMax) return null;

      return rawValue;
    }

    if (fieldType === 'tags') {
      if (typeof rawValue !== 'string') return null;
      const tags = rawValue
        .split(',')
        .map((tag) => tag.trim())
        .filter((tag) => tag !== '');
      const unique = Array.from(new Set(tags));
      if (
        unique.length > CardDefinitionLimits.tagsMaxCount ||
        unique.some((tag) => tag.length > CardDefinitionLimits.tagsMaxLength)
      ) {
        return null;
      }

      return unique;
    }

    if (typeof rawValue === 'boolean') return null;
    const text = typeof rawValue === 'number' ? String(rawValue) : rawValue.trim();
    if (text === '') return null;
    const parsed = Number(text);
    if (!Number.isFinite(parsed)) return null;
    if (fieldType === 'number') return parsed;

    return Number.isInteger(parsed) && parsed > 0 ? parsed : null;
  }

  /**
   * Нормализует подпись срока из формы.
   *
   * @param rawValue Сырое значение.
   */
  normalizeUntilInput(rawValue: string): string | null {
    const until = rawValue.trim();
    if (until === '' || until.length > CARD_TABLE_LIMITS.overrideUntilMax) return null;

    return until;
  }

  /**
   * Подпись фолбэк-бейджа для image-оверрайда.
   *
   * @param definition Определение.
   * @param fallback Фолбэк.
   */
  getImageFallbackLabel(definition: CardDefinition | null, fallback: CardTableImageFallback): string {
    const hasSummary = definition !== null && this.findImageSummary(definition, fallback.fileId) !== null;

    return hasSummary
      ? `Изображение #${fallback.fileId} (оверрайд)`
      : `Изображение #${fallback.fileId} (оверрайд, нет публичной сводки)`;
  }

  /**
   * Подпись поля оверрайда из схемы или код-фолбэк.
   *
   * @param field Код поля.
   * @param manifest Манифест.
   */
  getOverrideTitle(field: string, manifest?: RuleSetManifest): string {
    if (field === CARD_TABLE_LIMITS.destroyMarkerField) return 'Уничтожить в конце хода';
    if (!manifest) return field;
    for (const type of manifest.types) {
      const found = type.fields.find((entry) => entry.code === field);
      if (found) return found.title;
    }

    return field;
  }

  /**
   * Есть ли у карты активный маркер уничтожения в конце хода.
   *
   * @param card Экземпляр.
   */
  hasDestroyAtTurnEnd(card: Pick<CardInstanceView, 'overrides'>): boolean {
    return card.overrides.some(
      (override) => override.field === CARD_TABLE_LIMITS.destroyMarkerField && override.value === true,
    );
  }

  /**
   * Image-оверрайды без публичной сводки файла.
   *
   * @param card Экземпляр.
   * @param manifest Манифест.
   */
  getImageFallbacks(
    card: CardInstanceView,
    manifest: RuleSetManifest,
    failedFileIds: number[] = [],
  ): CardTableImageFallback[] {
    if (!card.definition || card.definition.form !== 'typed') return [];
    const fields = this.getSchemaFields(card.definition, manifest);
    const missing: CardTableImageFallback[] = [];
    card.overrides.forEach((override) => {
      if (override.field === CARD_TABLE_LIMITS.destroyMarkerField) return;
      const field = fields.find((entry) => entry.code === override.field);
      if (!field || field.type !== 'image') return;
      if (typeof override.value !== 'number' || !Number.isInteger(override.value) || override.value < 1) return;
      const summary = this.findImageSummary(card.definition as CardDefinition, override.value);
      if (!summary || failedFileIds.includes(override.value)) {
        missing.push({ field: override.field, fileId: override.value });
      }
    });

    return missing;
  }

  /**
   * Совместимо ли значение оверрайда с типом поля.
   *
   * @param fieldType Тип поля.
   * @param value Значение.
   */
  isCompatibleValue(fieldType: CardFieldType, value: unknown): boolean {
    if (value === null || value === undefined) return false;
    if (fieldType === 'tokens') return false;
    if (fieldType === 'text' || fieldType === 'html') return typeof value === 'string';
    if (fieldType === 'number') return typeof value === 'number' && Number.isFinite(value);
    if (fieldType === 'bool') return typeof value === 'boolean';
    if (fieldType === 'tags') {
      return Array.isArray(value) && value.every((tag) => typeof tag === 'string');
    }

    return typeof value === 'number' && Number.isInteger(value) && value > 0;
  }

  /**
   * Подпись срока без вычислений.
   *
   * @param until Строка.
   */
  getUntilLabel(until: string): string {
    if (until === 'turn') return 'до конца хода';
    if (until === 'round') return 'до конца раунда';
    if (until === 'permanent') return 'постоянно';
    if (until === 'end_of_turn') return 'в конце хода';

    return until;
  }

  /**
   * Короткое текстовое представление значения оверрайда.
   *
   * @param value Значение.
   */
  formatValue(value: OverrideValue): string {
    if (typeof value === 'string') return value;
    if (typeof value === 'number' || typeof value === 'boolean') return String(value);

    return JSON.stringify(value);
  }

  /**
   * Поля merged-схемы определения.
   *
   * @param definition Определение.
   * @param manifest Манифест.
   */
  private getSchemaFields(definition: CardDefinition, manifest?: RuleSetManifest): ManifestField[] {
    if (!manifest) return [];
    try {
      return getTypeSchemaService().resolve(manifest, definition.types, definition.types).fields;
    } catch {
      return [];
    }
  }

  /**
   * Фолбэк-тип поля по сохранённому значению, если манифеста нет.
   *
   * @param definition Определение.
   * @param field Код поля.
   */
  private inferFieldType(definition: CardDefinition, field: string): CardFieldType | null {
    if (definition.files && definition.files[field]) return 'image';
    const value: JsonValue | undefined = definition.fields[field];
    if (typeof value === 'string') return value.includes('<') ? 'html' : 'text';
    if (typeof value === 'number') return 'number';
    if (typeof value === 'boolean') return 'bool';
    if (Array.isArray(value)) {
      const isTokens =
        value.length > 0 &&
        value.every(
          (item) =>
            item !== null && typeof item === 'object' && !Array.isArray(item) && typeof item.definitionId === 'number',
        );

      return isTokens ? 'tokens' : 'tags';
    }

    return null;
  }

  /**
   * Нормализует совместимое значение или возвращает null.
   *
   * @param definition Определение.
   * @param field Код поля.
   * @param fieldType Тип поля.
   * @param value Значение.
   */
  private normalizeValue(
    definition: CardDefinition,
    field: string,
    fieldType: CardFieldType,
    value: OverrideValue,
  ): JsonValue | null {
    if (!this.isCompatibleValue(fieldType, value)) return null;
    if (fieldType === 'tags' && Array.isArray(value)) {
      const tags = value.filter((tag): tag is string => typeof tag === 'string').map((tag) => tag.trim());
      const unique = Array.from(new Set(tags.filter((tag) => tag !== '')));

      return unique;
    }

    if (fieldType === 'image' && typeof value === 'number') {
      return value;
    }

    if (typeof value === 'string' || typeof value === 'number' || typeof value === 'boolean') return value;
    if (field === CARD_TABLE_LIMITS.destroyMarkerField) return null;
    if (Array.isArray(value)) return cloneData(value);
    if (typeof value === 'object' && value !== null) {
      return cloneData(value) as JsonValue;
    }

    void definition;

    return null;
  }

  /**
   * Сводка файла из публичного payload определения.
   *
   * @param definition Определение.
   * @param fileId Id файла.
   */
  findImageSummary(definition: CardDefinition, fileId: number): CardFileSummary | null {
    if (definition.image?.id === fileId) return definition.image;
    if (definition.files) {
      for (const summary of Object.values(definition.files)) {
        if (summary.id === fileId) return summary;
      }
    }

    return null;
  }
}
