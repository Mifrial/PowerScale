import type { CardLayoutSlot } from '@/modules/Cards/Card/Enum/CardLayoutSlot';
import type { ManifestConflict } from '@/modules/Cards/Card/Dto/ManifestConflict';
import type { ManifestDeck } from '@/modules/Cards/Card/Dto/ManifestDeck';
import type { ManifestDeckSection } from '@/modules/Cards/Card/Dto/ManifestDeckSection';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestStarting } from '@/modules/Cards/Card/Dto/ManifestStarting';
import type { ManifestTokenType } from '@/modules/Cards/Card/Dto/ManifestTokenType';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';
import { cloneData } from '@/modules/Core/UI/Utils/cloneData';

/**
 * Чистые апдейтеры черновика манифеста без inline-мутаций в компонентах.
 */
export class ManifestMutationService {
  /**
   * Меняет название манифеста.
   *
   * @param manifest Манифест.
   * @param title Новое название.
   */
  updateTitle(manifest: RuleSetManifest, title: string): RuleSetManifest {
    const draft = cloneData(manifest);
    draft.title = title;

    return draft;
  }

  /**
   * Добавляет режим.
   *
   * @param manifest Манифест.
   * @param mode Новый режим.
   */
  addMode(manifest: RuleSetManifest, mode: ManifestMode): RuleSetManifest {
    const draft = cloneData(manifest);
    draft.modes.push(mode);

    return draft;
  }

  /**
   * Обновляет режим.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param title Новое название.
   * @param active Флаг.
   */
  updateMode(manifest: RuleSetManifest, modeCode: string, title: string, active: boolean): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      mode.title = title;
      mode.active = active;
    });
  }

  /**
   * Выключает/включает режим.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param active Флаг.
   */
  setModeActive(manifest: RuleSetManifest, modeCode: string, active: boolean): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      mode.active = active;
    });
  }

  /**
   * Удаляет только несохранённый режим.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param savedCodes Сохранённые коды.
   */
  removeMode(manifest: RuleSetManifest, modeCode: string, savedCodes: string[]): RuleSetManifest {
    if (savedCodes.includes(modeCode)) throw new Error('Сохранённый режим нельзя удалить, только выключить');
    const draft = cloneData(manifest);
    draft.modes = draft.modes.filter((mode) => mode.code !== modeCode);

    return draft;
  }

  /**
   * Добавляет зону в режим.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param zone Новая зона.
   */
  addZone(manifest: RuleSetManifest, modeCode: string, zone: ManifestZone): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      mode.zones.push(zone);
    });
  }

  /**
   * Обновляет зону.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param zoneCode Код зоны.
   * @param zone Новые поля зоны.
   */
  updateZone(manifest: RuleSetManifest, modeCode: string, zoneCode: string, zone: ManifestZone): RuleSetManifest {
    return this.updateZoneBy(manifest, modeCode, zoneCode, (item) => {
      Object.assign(item, zone);
    });
  }

  /**
   * Выключает/включает зону.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param zoneCode Код зоны.
   * @param active Флаг.
   */
  setZoneActive(manifest: RuleSetManifest, modeCode: string, zoneCode: string, active: boolean): RuleSetManifest {
    return this.updateZoneBy(manifest, modeCode, zoneCode, (zone) => {
      zone.active = active;
    });
  }

  /**
   * Удаляет несохранённую зону.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param zoneCode Код зоны.
   * @param savedPairs Сохранённые пары «режим + зона».
   */
  removeZone(manifest: RuleSetManifest, modeCode: string, zoneCode: string, savedPairs: string[]): RuleSetManifest {
    if (savedPairs.includes(`${modeCode}:${zoneCode}`)) {
      throw new Error('Сохранённую зону нельзя удалить, только выключить');
    }

    return this.updateModeBy(manifest, modeCode, (mode) => {
      mode.zones = mode.zones.filter((zone) => zone.code !== zoneCode);
    });
  }

  /**
   * Меняет стартовое наполнение зоны.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param zoneCode Код зоны.
   * @param starting Старт.
   */
  updateStarting(
    manifest: RuleSetManifest,
    modeCode: string,
    zoneCode: string,
    starting: ManifestStarting,
  ): RuleSetManifest {
    return this.updateZoneBy(manifest, modeCode, zoneCode, (zone) => {
      zone.starting = starting;
    });
  }

  /**
   * Обновляет описание состава колоды режима.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param deck Описание колоды или null.
   */
  updateModeDeck(manifest: RuleSetManifest, modeCode: string, deck: ManifestDeck | null): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      if (deck === null) delete mode.deck;
      else mode.deck = deck;
    });
  }

  /**
   * Добавляет секцию колоды.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param section Новая секция.
   */
  addDeckSection(manifest: RuleSetManifest, modeCode: string, section: ManifestDeckSection): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      if (!mode.deck) mode.deck = { sections: [], uniqueField: null };
      mode.deck.sections.push(section);
    });
  }

  /**
   * Обновляет секцию колоды.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param sectionCode Код секции.
   * @param section Новые поля.
   */
  updateDeckSection(
    manifest: RuleSetManifest,
    modeCode: string,
    sectionCode: string,
    section: ManifestDeckSection,
  ): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      const target = mode.deck?.sections.find((entry) => entry.code === sectionCode);
      if (target) Object.assign(target, section);
    });
  }

  /**
   * Удаляет несохранённую секцию колоды.
   *
   * @param manifest Манифест.
   * @param modeCode Код режима.
   * @param sectionCode Код секции.
   * @param savedCodes Сохранённые коды секций.
   */
  removeDeckSection(
    manifest: RuleSetManifest,
    modeCode: string,
    sectionCode: string,
    savedCodes: string[],
  ): RuleSetManifest {
    if (savedCodes.includes(sectionCode)) throw new Error('Сохранённую секцию колоды нельзя удалить');

    return this.updateModeBy(manifest, modeCode, (mode) => {
      if (!mode.deck) return;
      mode.deck.sections = mode.deck.sections.filter((section) => section.code !== sectionCode);
    });
  }

  /**
   * Добавляет тип карты.
   *
   * @param manifest Манифест.
   * @param type Новый тип.
   */
  addType(manifest: RuleSetManifest, type: ManifestType): RuleSetManifest {
    const draft = cloneData(manifest);
    draft.types.push(type);

    return draft;
  }

  /**
   * Обновляет заголовок и активность типа.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param title Название.
   * @param active Флаг.
   */
  updateType(
    manifest: RuleSetManifest,
    typeCode: string,
    title: string,
    active: boolean,
    icon?: string | null,
  ): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      type.title = title;
      type.active = active;
      if (icon !== undefined) type.icon = icon === '' ? null : icon;
    });
  }

  /**
   * Выключает/включает тип.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param active Флаг.
   */
  setTypeActive(manifest: RuleSetManifest, typeCode: string, active: boolean): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      type.active = active;
    });
  }

  /**
   * Разворачивать ли группу связей типа по умолчанию.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param expanded Флаг.
   */
  setTypeGroupExpanded(manifest: RuleSetManifest, typeCode: string, expanded: boolean): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      type.groupExpanded = expanded;
    });
  }

  /**
   * Удаляет несохранённый тип.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param savedCodes Сохранённые коды.
   */
  removeType(manifest: RuleSetManifest, typeCode: string, savedCodes: string[]): RuleSetManifest {
    if (savedCodes.includes(typeCode)) throw new Error('Сохранённый тип нельзя удалить, только выключить');
    const draft = cloneData(manifest);
    draft.types = draft.types.filter((type) => type.code !== typeCode);

    return draft;
  }

  /**
   * Добавляет поле в тип.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param field Новое поле.
   */
  addField(manifest: RuleSetManifest, typeCode: string, field: ManifestField): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      type.fields.push(field);
    });
  }

  /**
   * Обновляет поле типа.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param fieldCode Код поля.
   * @param field Новые поля.
   */
  updateField(manifest: RuleSetManifest, typeCode: string, fieldCode: string, field: ManifestField): RuleSetManifest {
    return this.updateFieldBy(manifest, typeCode, fieldCode, (item) => {
      Object.assign(item, field);
    });
  }

  /**
   * Выключает/включает поле.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param fieldCode Код поля.
   * @param active Флаг.
   */
  setFieldActive(manifest: RuleSetManifest, typeCode: string, fieldCode: string, active: boolean): RuleSetManifest {
    return this.updateFieldBy(manifest, typeCode, fieldCode, (field) => {
      field.active = active;
    });
  }

  /**
   * Удаляет несохранённое поле и убирает его из раскладки.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param fieldCode Код поля.
   * @param savedPairs Сохранённые пары «тип + поле».
   */
  removeField(manifest: RuleSetManifest, typeCode: string, fieldCode: string, savedPairs: string[]): RuleSetManifest {
    if (savedPairs.includes(`${typeCode}:${fieldCode}`)) {
      throw new Error('Сохранённое поле нельзя удалить, только выключить');
    }

    return this.updateTypeBy(manifest, typeCode, (type) => {
      type.fields = type.fields.filter((field) => field.code !== fieldCode);
      for (const slot of type.layout) {
        slot.fields = slot.fields.filter((code) => code !== fieldCode);
      }
    });
  }

  /**
   * Переносит поле в указанный слот.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param fieldCode Код поля.
   * @param targetSlot Целевой слот.
   * @param index Позиция в слоте.
   */
  assignFieldToSlot(
    manifest: RuleSetManifest,
    typeCode: string,
    fieldCode: string,
    targetSlot: CardLayoutSlot,
    index?: number,
  ): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      for (const slot of type.layout) {
        slot.fields = slot.fields.filter((code) => code !== fieldCode);
      }

      let slot = type.layout.find((entry) => entry.slot === targetSlot);
      if (!slot) {
        slot = { slot: targetSlot, fields: [] };
        type.layout.push(slot);
      }

      const position = index === undefined ? slot.fields.length : Math.max(0, Math.min(index, slot.fields.length));
      slot.fields.splice(position, 0, fieldCode);
    });
  }

  /**
   * Меняет порядок поля внутри слота.
   *
   * @param manifest Манифест.
   * @param typeCode Код типа.
   * @param slotKind Вид слота.
   * @param fromIndex Старый индекс.
   * @param toIndex Новый индекс.
   */
  moveFieldInSlot(
    manifest: RuleSetManifest,
    typeCode: string,
    slotKind: CardLayoutSlot,
    fromIndex: number,
    toIndex: number,
  ): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      const slot = type.layout.find((entry) => entry.slot === slotKind);
      if (!slot || fromIndex < 0 || fromIndex >= slot.fields.length) return;
      const target = Math.max(0, Math.min(toIndex, slot.fields.length - 1));
      const [fieldCode] = slot.fields.splice(fromIndex, 1);
      if (fieldCode !== undefined) slot.fields.splice(target, 0, fieldCode);
    });
  }

  /**
   * Добавляет тип жетона.
   *
   * @param manifest Манифест.
   * @param tokenType Тип жетона.
   */
  addTokenType(manifest: RuleSetManifest, tokenType: ManifestTokenType): RuleSetManifest {
    const draft = cloneData(manifest);
    draft.tokenTypes.push(tokenType);

    return draft;
  }

  /**
   * Обновляет тип жетона.
   *
   * @param manifest Манифест.
   * @param code Код жетона.
   * @param tokenType Новые поля.
   */
  updateTokenType(manifest: RuleSetManifest, code: string, tokenType: ManifestTokenType): RuleSetManifest {
    const draft = cloneData(manifest);
    const target = draft.tokenTypes.find((entry) => entry.code === code);
    if (target) Object.assign(target, tokenType);

    return draft;
  }

  /**
   * Выключает/включает тип жетона.
   *
   * @param manifest Манифест.
   * @param code Код жетона.
   * @param active Флаг.
   */
  setTokenTypeActive(manifest: RuleSetManifest, code: string, active: boolean): RuleSetManifest {
    const draft = cloneData(manifest);
    const target = draft.tokenTypes.find((entry) => entry.code === code);
    if (target) target.active = active;

    return draft;
  }

  /**
   * Удаляет несохранённый тип жетона.
   *
   * @param manifest Манифест.
   * @param code Код жетона.
   * @param savedCodes Сохранённые коды.
   */
  removeTokenType(manifest: RuleSetManifest, code: string, savedCodes: string[]): RuleSetManifest {
    if (savedCodes.includes(code)) throw new Error('Сохранённый жетон нельзя удалить, только выключить');
    const draft = cloneData(manifest);
    draft.tokenTypes = draft.tokenTypes.filter((entry) => entry.code !== code);

    return draft;
  }

  /**
   * Ищет удалённый сохранённый код или пару между старым и новым манифестом.
   *
   * @param oldManifest Сохранённый манифест.
   * @param newManifest Новый манифест.
   */
  findPreservedConflict(oldManifest: RuleSetManifest, newManifest: RuleSetManifest): ManifestConflict | null {
    return (
      this.findModeConflict(oldManifest, newManifest) ??
      this.findTypeConflict(oldManifest, newManifest) ??
      this.findTokenConflict(oldManifest, newManifest)
    );
  }

  private findModeConflict(oldManifest: RuleSetManifest, newManifest: RuleSetManifest): ManifestConflict | null {
    for (const oldMode of oldManifest.modes) {
      const newMode = newManifest.modes.find((mode) => mode.code === oldMode.code);
      if (!newMode) return { kind: 'mode', code: oldMode.code };
      for (const oldZone of oldMode.zones) {
        if (!newMode.zones.some((zone) => zone.code === oldZone.code)) {
          return { kind: 'zone', code: oldZone.code, modeCode: oldMode.code };
        }
      }
    }

    return null;
  }

  private findTypeConflict(oldManifest: RuleSetManifest, newManifest: RuleSetManifest): ManifestConflict | null {
    for (const oldType of oldManifest.types) {
      const newType = newManifest.types.find((type) => type.code === oldType.code);
      if (!newType) return { kind: 'type', code: oldType.code };
      for (const oldField of oldType.fields) {
        if (!newType.fields.some((field) => field.code === oldField.code)) {
          return { kind: 'field', code: oldField.code, typeCode: oldType.code };
        }
      }
    }

    return null;
  }

  private findTokenConflict(oldManifest: RuleSetManifest, newManifest: RuleSetManifest): ManifestConflict | null {
    for (const oldToken of oldManifest.tokenTypes) {
      if (!newManifest.tokenTypes.some((token) => token.code === oldToken.code)) {
        return { kind: 'tokenType', code: oldToken.code };
      }
    }

    return null;
  }

  private updateModeBy(
    manifest: RuleSetManifest,
    modeCode: string,
    updater: (mode: ManifestMode) => void,
  ): RuleSetManifest {
    const draft = cloneData(manifest);
    const mode = draft.modes.find((entry) => entry.code === modeCode);
    if (mode) updater(mode);

    return draft;
  }

  private updateZoneBy(
    manifest: RuleSetManifest,
    modeCode: string,
    zoneCode: string,
    updater: (zone: ManifestZone) => void,
  ): RuleSetManifest {
    return this.updateModeBy(manifest, modeCode, (mode) => {
      const zone = mode.zones.find((entry) => entry.code === zoneCode);
      if (zone) updater(zone);
    });
  }

  private updateTypeBy(
    manifest: RuleSetManifest,
    typeCode: string,
    updater: (type: ManifestType) => void,
  ): RuleSetManifest {
    const draft = cloneData(manifest);
    const type = draft.types.find((entry) => entry.code === typeCode);
    if (type) updater(type);

    return draft;
  }

  private updateFieldBy(
    manifest: RuleSetManifest,
    typeCode: string,
    fieldCode: string,
    updater: (field: ManifestField) => void,
  ): RuleSetManifest {
    return this.updateTypeBy(manifest, typeCode, (type) => {
      const field = type.fields.find((entry) => entry.code === fieldCode);
      if (field) updater(field);
    });
  }
}
