import type { CardFieldType } from '@/modules/Cards/Card/Enum/CardFieldType';
import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { getTypeSchemaService } from '@/modules/Cards/Card/init';
import { cardImageDisplayService } from '@/modules/Cards/CardSet/Service/Instance/cardImageDisplayService';
import type { TypeSchema } from '@/modules/Cards/Card/Dto/TypeSchema';
import type { CardDefinition } from '@/modules/Cards/CardSet/Dto/CardDefinition';
import type { CardFileSummary } from '@/modules/Cards/CardSet/Dto/CardFileSummary';
import type { CardPreviewField } from '@/modules/Cards/CardSet/Dto/CardPreviewField';
import type { CardPreviewModel } from '@/modules/Cards/CardSet/Dto/CardPreviewModel';
import type { TokenSpec } from '@/modules/Cards/Card/Dto/TokenSpec';

/**
 * Собирает view-модель предпросмотра карты по активной схеме типов.
 */
export class CardDefinitionViewService {
  /**
   * Строит модель предпросмотра.
   *
   * @param definition Определение карты.
   * @param manifest Манифест системы правил.
   */
  build(definition: CardDefinition, manifest: RuleSetManifest): CardPreviewModel {
    const model: CardPreviewModel = {
      name: definition.name,
      form: definition.form,
      types: definition.types,
      image: definition.image ?? null,
      imageId: definition.imageId,
      imageDisplay: cardImageDisplayService.normalize(definition.imageDisplay),
      slots: [],
    };
    if (definition.form === 'image') return model;

    let schema: TypeSchema;
    try {
      schema = getTypeSchemaService().resolve(manifest, definition.types, definition.types);
    } catch {
      return model;
    }

    const files = definition.files ?? {};
    for (const slot of schema.slots) {
      const fields = slot.fields
        .map((fieldCode) => schema.fields.find((field) => field.code === fieldCode))
        .filter((field): field is ManifestField => field !== undefined)
        .map((field) => this.toPreviewField(field, definition.fields[field.code], files[field.code] ?? null))
        .filter((field): field is CardPreviewField => field !== null);
      if (fields.length > 0) model.slots.push({ slot: slot.slot, fields });
    }

    return model;
  }

  /**
   * Поля указанного слота модели.
   *
   * @param model Модель предпросмотра.
   * @param slot Слот раскладки.
   */
  getSlotFields(model: CardPreviewModel, slot: CardLayoutSlot): CardPreviewField[] {
    return model.slots.find((entry) => entry.slot === slot)?.fields ?? [];
  }

  /**
   * Есть ли у поля значение, которое стоит выводить.
   *
   * @param field Поле предпросмотра.
   */
  isDisplayField(field: CardPreviewField): boolean {
    if (field.type === 'bool') return field.booleanValue === true;
    if (field.type === 'tags') return field.tags.length > 0;
    if (field.type === 'tokens') return field.tokens.length > 0;
    if (field.type === 'text') {
      const trimmed = field.text.trim();

      return trimmed !== '' && trimmed !== '—' && trimmed !== '-';
    }
    if (field.type === 'image') return field.fileId !== null || field.summary !== null;

    return true;
  }

  /**
   * Короткий текст поля для строки/статблока.
   *
   * @param field Поле предпросмотра.
   */
  formatInlineField(field: CardPreviewField): string {
    if (field.type === 'tags') return field.tags.join(', ');
    if (field.type === 'tokens') return field.tokens.map((token) => `${token.name} ×${token.count}`).join(', ');
    if (field.type === 'bool') return field.booleanValue === true ? field.title : '';
    if (field.type === 'text') {
      const trimmed = field.text.trim();

      return trimmed === '—' || trimmed === '-' ? '' : trimmed;
    }

    return field.text;
  }

  private toPreviewField(
    field: ManifestField,
    value: unknown,
    summary: CardFileSummary | null,
  ): CardPreviewField | null {
    const base: CardPreviewField = {
      code: field.code,
      title: field.title,
      type: field.type,
      icon: field.icon ?? null,
      color: field.color ?? null,
      text: '',
      tags: [],
      tokens: [],
      booleanValue: null,
      html: '',
      isImage: false,
      fileId: null,
      summary: null,
    };
    if (!this.isVisibleValue(field.type, value)) return null;

    if (field.type === 'tags' && Array.isArray(value)) {
      base.tags = value.filter((item): item is string => typeof item === 'string');

      return base.tags.length > 0 ? base : null;
    }

    if (field.type === 'bool' && typeof value === 'boolean') {
      base.booleanValue = value;

      return base;
    }

    if (field.type === 'image') {
      base.isImage = true;
      base.fileId = typeof value === 'number' ? value : null;
      base.summary = summary;

      return base;
    }

    if (field.type === 'html' && typeof value === 'string') {
      base.html = value;

      return base;
    }

    if (field.type === 'tokens') {
      base.tokens = this.getTokenSpecs(value);

      return base.tokens.length > 0 ? base : null;
    }

    base.text = String(value);

    return base;
  }

  private isVisibleValue(type: CardFieldType, value: unknown): boolean {
    if (value === null || value === undefined) return false;
    if (type === 'text' || type === 'html') return typeof value === 'string' && value.trim() !== '';
    if (type === 'number') return typeof value === 'number' && Number.isFinite(value);
    if (type === 'tags') return Array.isArray(value) && value.length > 0;
    if (type === 'bool') return typeof value === 'boolean';
    if (type === 'tokens') return this.getTokenSpecs(value).length > 0;

    return typeof value === 'number' && value > 0;
  }

  private getTokenSpecs(value: unknown): TokenSpec[] {
    if (!Array.isArray(value)) return [];

    return value.filter(
      (item): item is TokenSpec =>
        item !== null &&
        typeof item === 'object' &&
        !Array.isArray(item) &&
        typeof item.definitionId === 'number' &&
        typeof item.count === 'number' &&
        typeof item.name === 'string',
    );
  }
}
