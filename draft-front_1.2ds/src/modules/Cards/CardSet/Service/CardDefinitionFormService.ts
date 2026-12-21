import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { JsonValue } from '@/modules/Cards/Card/Dto/JsonValue';
import type { CardForm } from '@/modules/Cards/Card/Enum/CardForm';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { TokenSpec } from '@/modules/Cards/Card/Dto/TokenSpec';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { TypeSchema } from '@/modules/Cards/Card/Dto/TypeSchema';
import type { CardDefinitionCreateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionCreateRequest';
import type { CardDefinitionUpdateRequest } from '@/modules/Cards/CardSet/Dto/CardDefinitionUpdateRequest';
import type { CardImageDisplay } from '@/modules/Cards/CardSet/Dto/CardImageDisplay';
import type { CardStartingCard } from '@/modules/Cards/CardSet/Dto/CardStartingCard';
import type { CardStartingCounter } from '@/modules/Cards/CardSet/Dto/CardStartingCounter';
import { CardImageDisplayService } from '@/modules/Cards/CardSet/Service/CardImageDisplayService';
import { CardDefinitionLimits } from '@/modules/Cards/CardSet/Constant/CardDefinitionLimits';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { richTextCompatibilityService } from '@/modules/Messages/Inline/init';
import type { CardHtmlService } from '@/modules/Cards/CardSet/Service/CardHtmlService';

type RawFieldValue = unknown;

/**
 * Валидация и нормализация формы определения карты по схеме типов.
 */
export class CardDefinitionFormService {
  constructor(
    private readonly cardHtmlService: CardHtmlService,
    private readonly imageDisplayService: CardImageDisplayService = new CardImageDisplayService(),
  ) {}

  /**
   * Проверяет форму создания карты.
   *
   * @param manifest Манифест системы.
   * @param input Полная форма.
   */
  validateCreate(
    manifest: RuleSetManifest,
    input: {
      setId: number;
      form: CardForm;
      types: string[];
      name: string;
      fields: Record<string, RawFieldValue>;
      imageId: number | null;
      imageDisplay?: CardImageDisplay;
      startingCards?: CardStartingCard[];
      startingCounters?: CardStartingCounter[];
      requiredCards?: number[];
      deckable?: boolean;
    },
  ): { payload: CardDefinitionCreateRequest | null; errors: Record<string, string> } {
    const errors = this.commonErrors(manifest, input, [], true);
    if (Object.keys(errors).length > 0) return { payload: null, errors };

    return {
      payload: {
        setId: input.setId,
        form: input.form,
        types: [...input.types],
        name: input.name.trim(),
        fields: this.cleanFields(manifest, input, [], true),
        imageId: input.imageId,
        imageDisplay: this.imageDisplayService.normalize(input.imageDisplay),
        startingCards: this.cleanStartingCards(input.startingCards),
        startingCounters: this.cleanStartingCounters(input.startingCounters),
        requiredCards: this.cleanRequiredCards(input.requiredCards),
        deckable: input.deckable !== false,
      },
      errors,
    };
  }

  /**
   * Проверяет полную форму правки карты.
   *
   * @param manifest Манифест системы.
   * @param input Полная форма с id.
   * @param previousTypes Прежние типы карты.
   */
  validateUpdate(
    manifest: RuleSetManifest,
    input: {
      id: number;
      form: CardForm;
      types: string[];
      name: string;
      fields: Record<string, RawFieldValue>;
      imageId: number | null;
      imageDisplay?: CardImageDisplay;
      startingCards?: CardStartingCard[];
      startingCounters?: CardStartingCounter[];
      requiredCards?: number[];
      deckable?: boolean;
    },
    previousTypes: string[] = [],
  ): { payload: CardDefinitionUpdateRequest | null; errors: Record<string, string> } {
    const errors = this.commonErrors(manifest, input, previousTypes, false);
    if (Object.keys(errors).length > 0) return { payload: null, errors };

    return {
      payload: {
        id: input.id,
        form: input.form,
        types: [...input.types],
        name: input.name.trim(),
        fields: this.cleanFields(manifest, input, previousTypes, false),
        imageId: input.imageId,
        imageDisplay: this.imageDisplayService.normalize(input.imageDisplay),
        startingCards: this.cleanStartingCards(input.startingCards),
        startingCounters: this.cleanStartingCounters(input.startingCounters),
        requiredCards: this.cleanRequiredCards(input.requiredCards),
        deckable: input.deckable !== false,
      },
      errors,
    };
  }

  /**
   * Предупреждает о неподдерживаемой визуальным редактором разметке в HTML-полях.
   *
   * @param manifest Манифест системы.
   * @param input Поля формы.
   */
  htmlCompatibilityWarning(
    manifest: RuleSetManifest,
    input: { form: CardForm; types: string[]; fields: Record<string, RawFieldValue> },
  ): string | null {
    if (input.form !== 'typed') return null;
    let schema: TypeSchema;
    try {
      schema = getTypeSchemaService().resolve(manifest, input.types, input.types);
    } catch {
      return null;
    }

    const tokens = new Set<string>();
    for (const field of schema.fields) {
      if (field.type !== 'html') continue;
      const value = input.fields[field.code];
      if (typeof value !== 'string') continue;
      for (const token of richTextCompatibilityService.detect(value)) tokens.add(token);
    }
    if (tokens.size === 0) return null;

    return `HTML-поля содержат разметку, которую визуальный редактор не сохранит: ${Array.from(tokens).join(', ')}`;
  }

  /**
   * Оставляет в карте полей только ключи активной схемы.
   *
   * @param fields Поля карты.
   * @param schema Объединённая схема.
   */
  keepSchemaFields(fields: Record<string, RawFieldValue>, schema: TypeSchema): Record<string, RawFieldValue> {
    const codes = new Set(schema.fields.map((field) => field.code));
    const result: Record<string, RawFieldValue> = {};
    for (const [code, value] of Object.entries(fields)) {
      if (codes.has(code)) result[code] = value;
    }

    return result;
  }

  private commonErrors(
    manifest: RuleSetManifest,
    input: {
      form: CardForm;
      types: string[];
      name: string;
      fields: Record<string, RawFieldValue>;
      imageId: number | null;
      startingCards?: CardStartingCard[];
      startingCounters?: CardStartingCounter[];
      requiredCards?: number[];
      deckable?: boolean;
    },
    allowedInactiveTypes: string[],
    strictUnknown: boolean,
  ): Record<string, string> {
    const errors: Record<string, string> = {};
    this.validateName(input.name, errors);
    this.validateMetadata(manifest, input, errors);
    if (input.form === 'image') {
      this.validateImageForm(input, errors);
    } else if (input.form === 'typed') {
      this.validateTypedForm(manifest, input, allowedInactiveTypes, strictUnknown, errors);
    } else {
      errors.form = 'Неизвестная форма карты';
    }

    return errors;
  }

  private validateName(name: string, errors: Record<string, string>): void {
    const trimmed = name.trim();
    if (trimmed === '' || trimmed.length > CardDefinitionLimits.nameMax) {
      errors.name = 'Название обязательно и не длиннее 255 символов';
    }
  }

  private validateImageForm(
    input: { types: string[]; fields: Record<string, RawFieldValue>; imageId: number | null },
    errors: Record<string, string>,
  ): void {
    if (!Array.isArray(input.types) || input.types.length > 0) errors.types = 'У карты-картинки не должно быть типов';
    if (!this.isFieldMap(input.fields) || Object.keys(input.fields).length > 0) {
      errors.fields = 'У карты-картинки поля должны быть пустым объектом';
    }

    if (!this.isPositiveInt(input.imageId)) errors.imageId = 'Для карты-картинки нужен файл изображения';
  }

  private validateTypedForm(
    manifest: RuleSetManifest,
    input: { types: string[]; fields: Record<string, RawFieldValue>; imageId: number | null },
    allowedInactiveTypes: string[],
    strictUnknown: boolean,
    errors: Record<string, string>,
  ): void {
    if (!this.isFieldMap(input.fields)) {
      errors.fields = 'Поля карты должны быть JSON-объектом';
    }

    if (input.imageId !== null && !this.isPositiveInt(input.imageId)) {
      errors.imageId = 'Некорректный идентификатор изображения';
    }

    let schema: TypeSchema;
    try {
      schema = getTypeSchemaService().resolve(manifest, input.types, allowedInactiveTypes);
    } catch (caught) {
      errors.types = caught instanceof ActionFailure ? caught.message : 'Некорректный набор типов';

      return;
    }

    if (!this.isFieldMap(input.fields)) return;
    this.validateFields(schema.fields, input.fields, strictUnknown, errors);
  }

  private validateFields(
    fields: ManifestField[],
    values: Record<string, RawFieldValue>,
    strictUnknown: boolean,
    errors: Record<string, string>,
  ): void {
    const known = new Set(fields.map((field) => field.code));
    if (strictUnknown) {
      for (const code of Object.keys(values)) {
        if (!known.has(code)) errors[`fields.${code}`] = `Неизвестное поле: ${code}`;
      }
    }

    for (const field of fields) {
      const present = Object.prototype.hasOwnProperty.call(values, field.code);
      if (!present) {
        if (field.required) errors[`fields.${field.code}`] = `Поле «${field.title}» обязательно`;
        continue;
      }

      const error = this.fieldError(field, values[field.code]);
      if (error !== null) errors[`fields.${field.code}`] = error;
    }
  }

  private fieldError(field: ManifestField, value: RawFieldValue): string | null {
    if (field.type === 'image') {
      if (value === null && !field.required) return null;
      if (!this.isPositiveInt(value)) return 'Нужен идентификатор файла';

      return null;
    }

    const normalized = this.normalizeValue(field.type, value);
    if (normalized === undefined) return 'Неверный тип или лимит значения';
    if (field.required && this.isEmptyValue(field.type, normalized)) return 'Поле обязательно';

    return null;
  }

  private cleanFields(
    manifest: RuleSetManifest,
    input: { form: CardForm; types: string[]; fields: Record<string, RawFieldValue> },
    allowedInactiveTypes: string[],
    strictUnknown: boolean,
  ): Record<string, JsonValue> {
    if (input.form === 'image') return {};
    let schema: TypeSchema;
    try {
      schema = getTypeSchemaService().resolve(manifest, input.types, allowedInactiveTypes);
    } catch {
      return {};
    }

    const result: Record<string, JsonValue> = {};
    for (const field of schema.fields) {
      if (!Object.prototype.hasOwnProperty.call(input.fields, field.code)) continue;
      const value = this.normalizeValue(field.type, input.fields[field.code]);
      if (value === undefined) continue;
      if (field.type === 'html' && typeof value === 'string') result[field.code] = this.cardHtmlService.sanitize(value);
      else result[field.code] = value;
    }

    if (!strictUnknown) {
      // Неописанные ключи не отправляем: сервер сохраняет свои stale-значения.
    }

    return result;
  }

  private normalizeValue(type: CardFieldType, value: RawFieldValue): JsonValue | undefined {
    if (type === 'text') {
      if (typeof value !== 'string' || value.length > CardDefinitionLimits.textMax) return undefined;

      return value;
    }

    if (type === 'number') {
      if (typeof value !== 'number' || !Number.isFinite(value)) return undefined;

      return value;
    }

    if (type === 'tags') {
      if (!Array.isArray(value)) return undefined;
      const tags: string[] = [];
      for (const item of value) {
        if (typeof item !== 'string') return undefined;
        const trimmed = item.trim();
        if (trimmed === '') continue;
        if (trimmed.length > CardDefinitionLimits.tagsMaxLength) return undefined;
        if (!tags.includes(trimmed)) tags.push(trimmed);
      }

      return tags.length > CardDefinitionLimits.tagsMaxCount ? undefined : tags;
    }

    if (type === 'bool') return typeof value === 'boolean' ? value : undefined;
    if (type === 'image') {
      if (value === null) return null;

      return this.isPositiveInt(value) ? value : undefined;
    }

    if (type === 'tokens') {
      if (!Array.isArray(value) || value.length > CardDefinitionLimits.tokensMaxCount) return undefined;
      const tokens: TokenSpec[] = [];
      const seen = new Set<number>();
      for (const item of value) {
        if (item === null || typeof item !== 'object' || Array.isArray(item)) return undefined;
        const spec = item as Record<string, unknown>;
        if (Object.keys(spec).length !== 3) return undefined;
        const definitionId = spec.definitionId;
        const count = spec.count;
        const name = typeof spec.name === 'string' ? spec.name.trim() : '';
        if (
          !this.isPositiveInt(definitionId) ||
          seen.has(definitionId) ||
          !this.isPositiveInt(count) ||
          count > CardDefinitionLimits.startingCountMax ||
          name === '' ||
          name.length > CardDefinitionLimits.nameMax
        ) {
          return undefined;
        }
        seen.add(definitionId);
        tokens.push({ definitionId, count, name });
      }

      return tokens;
    }

    if (typeof value !== 'string' || value.length > CardDefinitionLimits.htmlMax) return undefined;

    return value;
  }

  private isEmptyValue(type: CardFieldType, value: unknown): boolean {
    if (type === 'text') return typeof value !== 'string' || value.trim() === '';
    if (type === 'html') return typeof value !== 'string' || this.cardHtmlService.isEmpty(value);
    if (type === 'tags') return !Array.isArray(value) || value.length === 0;
    if (type === 'tokens') return !Array.isArray(value) || value.length === 0;
    if (type === 'image') return value === null;
    if (type === 'number') return typeof value !== 'number';

    return typeof value !== 'boolean';
  }

  private validateMetadata(
    manifest: RuleSetManifest,
    input: {
      startingCards?: CardStartingCard[];
      startingCounters?: CardStartingCounter[];
      requiredCards?: number[];
      deckable?: boolean;
    },
    errors: Record<string, string>,
  ): void {
    const cards = input.startingCards ?? [];
    if (!Array.isArray(cards) || cards.length > CardDefinitionLimits.startingCardsMax) {
      errors.startingCards = 'Слишком много стартовых карт';
    } else {
      const seen = new Set<number>();
      for (const card of cards) {
        if (
          !card ||
          typeof card !== 'object' ||
          Object.keys(card).length !== 2 ||
          !this.isPositiveInt(card.definitionId) ||
          !this.isPositiveInt(card.count) ||
          card.count > CardDefinitionLimits.startingCountMax ||
          seen.has(card.definitionId)
        ) {
          errors.startingCards = 'Некорректный список стартовых карт';

          break;
        }
        seen.add(card.definitionId);
      }
    }
    const counters = input.startingCounters ?? [];
    if (!Array.isArray(counters) || counters.length > CardDefinitionLimits.startingCountersMax) {
      errors.startingCounters = 'Слишком много стартовых жетонов';
    } else {
      const tokenCodes = new Set(manifest.tokenTypes.map((token) => token.code));
      const seen = new Set<string>();
      for (const counter of counters) {
        const type = typeof counter?.type === 'string' ? counter.type.trim() : '';
        if (
          !counter ||
          typeof counter !== 'object' ||
          Object.keys(counter).length !== 2 ||
          type === '' ||
          type.length > CardDefinitionLimits.counterTypeMax ||
          !tokenCodes.has(type) ||
          !this.isPositiveInt(counter.count) ||
          counter.count > CardDefinitionLimits.startingCountMax ||
          seen.has(type)
        ) {
          errors.startingCounters = 'Некорректный список стартовых жетонов';

          break;
        }
        seen.add(type);
      }
    }
    const required = input.requiredCards ?? [];
    if (!Array.isArray(required) || required.length > CardDefinitionLimits.requiredCardsMax) {
      errors.requiredCards = 'Слишком много требуемых карт';
    } else {
      const seen = new Set<number>();
      for (const id of required) {
        if (!this.isPositiveInt(id) || seen.has(id)) {
          errors.requiredCards = 'Некорректный список требуемых карт';

          break;
        }
        seen.add(id);
      }
    }
    if (input.deckable !== undefined && typeof input.deckable !== 'boolean') {
      errors.deckable = 'Флаг колоды должен быть boolean';
    }
  }

  private cleanStartingCards(cards: CardStartingCard[] | undefined): CardStartingCard[] {
    return (cards ?? []).map((card) => ({ definitionId: card.definitionId, count: card.count }));
  }

  private cleanStartingCounters(counters: CardStartingCounter[] | undefined): CardStartingCounter[] {
    return (counters ?? []).map((counter) => ({ type: counter.type.trim(), count: counter.count }));
  }

  private cleanRequiredCards(cards: number[] | undefined): number[] {
    return [...(cards ?? [])];
  }

  private isFieldMap(value: unknown): value is Record<string, RawFieldValue> {
    return value !== null && typeof value === 'object' && !Array.isArray(value);
  }

  private isPositiveInt(value: unknown): value is number {
    return typeof value === 'number' && Number.isInteger(value) && value > 0;
  }
}
