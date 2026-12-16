import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { EMPTY_LAYOUT_BLOCKS } from '@/modules/Cards/Card/Constant/Manifest/EMPTY_LAYOUT_BLOCKS';
import type { CardLayoutBlock } from '@/modules/Cards/Card/Enum/CardLayoutBlock';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutBlock } from '@/modules/Cards/Card/Dto/ManifestLayoutBlock';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import type { TypeSchema } from '@/modules/Cards/Card/Dto/TypeSchema';

/**
 * Объединяет активные типы карты в поля и блоки без дублей.
 */
export class TypeSchemaService {
  /**
   * Собирает схему выбранных типов.
   *
   * @param manifest Манифест системы правил.
   * @param types Коды выбранных типов.
   * @param allowedInactiveTypes Прежние неактивные типы карты.
   */
  resolve(manifest: RuleSetManifest, types: string[], allowedInactiveTypes: string[] = []): TypeSchema {
    const selected = this.selectTypes(manifest, types, allowedInactiveTypes);
    const fields = this.mergeFields(selected);
    const fieldCodes = new Set(fields.map((field) => field.code));

    return { fields, blocks: this.mergeBlocks(selected, fieldCodes) };
  }

  /**
   * Активные типы манифеста.
   *
   * @param manifest Манифест.
   */
  getActiveTypes(manifest: RuleSetManifest): ManifestType[] {
    return manifest.types.filter((type) => type.active !== false);
  }

  /**
   * Активные поля типа.
   *
   * @param type Тип карты.
   */
  getActiveFields(type: ManifestType): ManifestField[] {
    return type.fields.filter((field) => field.active !== false);
  }

  /**
   * Находит поле типа по коду.
   *
   * @param type Тип карты.
   * @param code Код поля.
   */
  findFieldByCode(type: ManifestType, code: string): ManifestField | undefined {
    return type.fields.find((field) => field.code === code);
  }

  private selectTypes(manifest: RuleSetManifest, types: string[], allowedInactiveTypes: string[]): ManifestType[] {
    if (types.length === 0) {
      throw new ActionFailure('CARD_INVALID', 'Список типов карты не должен быть пустым');
    }

    const byCode = new Map(manifest.types.map((type) => [type.code, type]));
    const allowed = new Set(allowedInactiveTypes);
    const seen = new Set<string>();
    const selected: ManifestType[] = [];
    for (const code of types) {
      if (typeof code !== 'string' || code === '') {
        throw new ActionFailure('CARD_INVALID', 'Некорректный код типа карты');
      }

      if (seen.has(code)) {
        throw new ActionFailure('CARD_INVALID', `Тип карты указан дважды: ${code}`);
      }

      const type = byCode.get(code);
      if (!type) {
        throw new ActionFailure('CARD_INVALID', `Неизвестный тип карты: ${code}`);
      }

      if (type.active === false && !allowed.has(code)) {
        throw new ActionFailure('CARD_INVALID', `Тип карты выключен: ${code}`);
      }

      seen.add(code);
      selected.push(type);
    }

    return selected;
  }

  private mergeFields(types: ManifestType[]): ManifestField[] {
    const byCode = new Map<string, ManifestField>();
    const order: string[] = [];
    for (const type of types) {
      for (const field of type.fields) {
        if (field.active === false) continue;
        const existing = byCode.get(field.code);
        if (!existing) {
          byCode.set(field.code, field);
          order.push(field.code);
          continue;
        }

        if (existing.type !== field.type || existing.title !== field.title) {
          throw new ActionFailure('CARD_INVALID', `Несовместимое объявление поля: ${field.code}`);
        }

        byCode.set(field.code, { ...existing, required: existing.required || field.required, active: true });
      }
    }

    return order.map((code) => byCode.get(code)).filter((field): field is ManifestField => field !== undefined);
  }

  private mergeBlocks(types: ManifestType[], activeFieldCodes: Set<string>): ManifestLayoutBlock[] {
    const order: CardLayoutBlock[] = [];
    const fieldsByBlock = new Map<CardLayoutBlock, string[]>();
    const seen = new Map<CardLayoutBlock, Set<string>>();
    for (const type of types) {
      for (const block of type.layout) {
        if (!fieldsByBlock.has(block.block)) {
          order.push(block.block);
          fieldsByBlock.set(block.block, []);
          seen.set(block.block, new Set());
        }

        const blockFields = fieldsByBlock.get(block.block) ?? [];
        const blockSeen = seen.get(block.block) ?? new Set<string>();
        for (const fieldCode of block.fields) {
          if (!activeFieldCodes.has(fieldCode) || blockSeen.has(fieldCode)) continue;
          blockSeen.add(fieldCode);
          blockFields.push(fieldCode);
        }
      }
    }

    const blocks: ManifestLayoutBlock[] = [];
    for (const block of order) {
      const fields = fieldsByBlock.get(block) ?? [];
      if (fields.length === 0 && !EMPTY_LAYOUT_BLOCKS.includes(block)) continue;
      blocks.push({ block, fields });
    }

    return blocks;
  }
}
