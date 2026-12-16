import { ActionFailure } from '@/modules/Core/Engine/Service/ActionFailure';
import { EMPTY_LAYOUT_SLOTS } from '@/modules/Cards/Card/Constant/Manifest/EMPTY_LAYOUT_SLOTS';
import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutSlot } from '@/modules/Cards/Card/Dto/ManifestLayoutSlot';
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

    return { fields, slots: this.mergeSlots(selected, fieldCodes) };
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

        if (
          existing.type !== field.type ||
          existing.title !== field.title ||
          (existing.icon ?? null) !== (field.icon ?? null) ||
          (existing.color ?? null) !== (field.color ?? null)
        ) {
          throw new ActionFailure('CARD_INVALID', `Несовместимое объявление поля: ${field.code}`);
        }

        byCode.set(field.code, { ...existing, required: existing.required || field.required, active: true });
      }
    }

    return order.map((code) => byCode.get(code)).filter((field): field is ManifestField => field !== undefined);
  }

  private mergeSlots(types: ManifestType[], activeFieldCodes: Set<string>): ManifestLayoutSlot[] {
    const order: CardLayoutSlot[] = [];
    const fieldsBySlot = new Map<CardLayoutSlot, string[]>();
    const seen = new Map<CardLayoutSlot, Set<string>>();
    for (const type of types) {
      for (const slot of type.layout) {
        if (!fieldsBySlot.has(slot.slot)) {
          order.push(slot.slot);
          fieldsBySlot.set(slot.slot, []);
          seen.set(slot.slot, new Set());
        }

        const slotFields = fieldsBySlot.get(slot.slot) ?? [];
        const slotSeen = seen.get(slot.slot) ?? new Set<string>();
        for (const fieldCode of slot.fields) {
          if (!activeFieldCodes.has(fieldCode) || slotSeen.has(fieldCode)) continue;
          slotSeen.add(fieldCode);
          slotFields.push(fieldCode);
        }
      }
    }

    const slots: ManifestLayoutSlot[] = [];
    for (const slot of order) {
      const fields = fieldsBySlot.get(slot) ?? [];
      if (fields.length === 0 && !EMPTY_LAYOUT_SLOTS.includes(slot)) continue;
      slots.push({ slot, fields });
    }

    return slots;
  }
}
