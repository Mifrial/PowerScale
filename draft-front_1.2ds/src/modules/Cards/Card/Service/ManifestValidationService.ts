import { CARD_BLOCK_FIELD_TYPES } from '@/modules/Cards/Card/Constant/Manifest/CARD_BLOCK_FIELD_TYPES';
import { CARD_FIELD_TYPES } from '@/modules/Cards/Card/Constant/Manifest/CARD_FIELD_TYPES';
import { CARD_LAYOUT_BLOCKS } from '@/modules/Cards/Card/Constant/Manifest/CARD_LAYOUT_BLOCKS';
import { EMPTY_LAYOUT_BLOCKS } from '@/modules/Cards/Card/Constant/Manifest/EMPTY_LAYOUT_BLOCKS';
import { MANIFEST_CODE_PATTERN } from '@/modules/Cards/Card/Constant/Manifest/MANIFEST_CODE_PATTERN';
import { MANIFEST_LIMITS } from '@/modules/Cards/Card/Constant/Manifest/MANIFEST_LIMITS';
import { STARTING_SOURCES } from '@/modules/Cards/Card/Constant/Manifest/STARTING_SOURCES';
import { ZONE_KINDS } from '@/modules/Cards/Card/Constant/Manifest/ZONE_KINDS';
import { ZONE_SCOPES } from '@/modules/Cards/Card/Constant/Manifest/ZONE_SCOPES';
import { ZONE_VISIBILITIES } from '@/modules/Cards/Card/Constant/Manifest/ZONE_VISIBILITIES';
import type { ManifestField } from '@/modules/Cards/Card/Dto/ManifestField';
import type { ManifestLayoutBlock } from '@/modules/Cards/Card/Dto/ManifestLayoutBlock';
import type { ManifestMode } from '@/modules/Cards/Card/Dto/ManifestMode';
import type { ManifestStarting } from '@/modules/Cards/Card/Dto/ManifestStarting';
import type { ManifestTokenType } from '@/modules/Cards/Card/Dto/ManifestTokenType';
import type { ManifestType } from '@/modules/Cards/Card/Dto/ManifestType';
import type { ManifestZone } from '@/modules/Cards/Card/Dto/ManifestZone';
import type { RuleSetManifest } from '@/modules/Cards/Card/Dto/RuleSetManifest';

/**
 * Клиентская проверка манифеста по тем же правилам, что и серверная схема.
 */
export class ManifestValidationService {
  /**
   * Возвращает список ошибок схемы.
   *
   * @param manifest Манифест для проверки.
   */
  validate(manifest: RuleSetManifest): string[] {
    const errors: string[] = [];
    this.validateRoot(manifest, errors);
    this.validateModes(manifest, errors);
    this.validateTypes(manifest, errors);
    this.validateTokenTypes(manifest, errors);

    return errors;
  }

  private validateRoot(manifest: RuleSetManifest, errors: string[]): void {
    if (!MANIFEST_CODE_PATTERN.test(manifest.code)) errors.push('Код системы не соответствует шаблону');
    if (manifest.title.trim() === '' || manifest.title.trim().length > MANIFEST_LIMITS.titleMaxLength) {
      errors.push('Название системы пустое или слишком длинное');
    }
  }

  private validateModes(manifest: RuleSetManifest, errors: string[]): void {
    if (manifest.modes.length === 0 || manifest.modes.length > MANIFEST_LIMITS.modes) {
      errors.push('Число режимов вне допустимых границ');
    }

    const codes = new Set<string>();
    for (const mode of manifest.modes) {
      if (!MANIFEST_CODE_PATTERN.test(mode.code)) errors.push(`Неверный код режима: ${mode.code}`);
      if (codes.has(mode.code)) errors.push(`Дубль режима: ${mode.code}`);
      codes.add(mode.code);
      this.validateTitle(mode.title, `режима ${mode.code}`, errors);
      this.validateZones(mode, errors);
    }
  }

  private validateZones(mode: ManifestMode, errors: string[]): void {
    if (mode.zones.length === 0 || mode.zones.length > MANIFEST_LIMITS.zonesPerMode) {
      errors.push(`Число зон режима ${mode.code} вне границ`);
    }

    const codes = new Set<string>();
    let hasSeatDeck = false;
    for (const zone of mode.zones) {
      if (zone.kind === 'deck' && zone.scope === 'seat') hasSeatDeck = true;
      this.validateZone(zone, mode.code, errors);
      if (codes.has(zone.code)) errors.push(`Дубль зоны ${zone.code} в режиме ${mode.code}`);
      codes.add(zone.code);
    }

    for (const zone of mode.zones) {
      if (zone.starting.source === 'drawFromDeck' && !hasSeatDeck) {
        errors.push(`Для добора из колоды в режиме ${mode.code} нет личной зоны колоды`);
      }
    }
  }

  private validateZone(zone: ManifestZone, modeCode: string, errors: string[]): void {
    const label = `зоны ${modeCode}.${zone.code}`;
    if (!MANIFEST_CODE_PATTERN.test(zone.code)) errors.push(`Неверный код зоны ${modeCode}.${zone.code}`);
    this.validateTitle(zone.title, label, errors);
    if (!ZONE_SCOPES.includes(zone.scope)) errors.push(`Неверная область ${label}`);
    if (!ZONE_KINDS.includes(zone.kind)) errors.push(`Неверный вид ${label}`);
    if (!ZONE_VISIBILITIES.includes(zone.visibility)) errors.push(`Неверная видимость ${label}`);
    if (zone.scope === 'table' && (zone.ownerOnly || zone.visibility === 'private')) {
      errors.push(`Табличная зона ${label} не может быть личной`);
    }

    this.validateStarting(zone, modeCode, errors);
  }

  private validateStarting(zone: ManifestZone, modeCode: string, errors: string[]): void {
    const starting = zone.starting;
    if (!STARTING_SOURCES.includes(starting.source)) {
      errors.push(`Неверный источник старта зоны ${zone.code}`);

      return;
    }

    this.validateStartingFields(zone, modeCode, starting, errors);
  }

  private validateStartingFields(
    zone: ManifestZone,
    modeCode: string,
    starting: ManifestStarting,
    errors: string[],
  ): void {
    const label = `старта зоны ${modeCode}.${zone.code}`;
    if (starting.source === 'none') {
      if (
        starting.count !== undefined ||
        starting.min !== undefined ||
        starting.max !== undefined ||
        starting.shuffle !== undefined
      ) {
        errors.push(`${label}: лишние поля`);
      }

      return;
    }

    if (starting.source === 'seatDeck') {
      if (
        zone.kind !== 'deck' ||
        zone.scope !== 'seat' ||
        typeof starting.shuffle !== 'boolean' ||
        starting.count !== undefined ||
        starting.min !== undefined ||
        starting.max !== undefined
      ) {
        errors.push(`${label}: seatDeck требует личную колоду и shuffle`);
      }

      return;
    }

    if (starting.source === 'drawFromDeck') {
      const validCount =
        typeof starting.count === 'number' &&
        starting.count >= MANIFEST_LIMITS.drawCountMin &&
        starting.count <= MANIFEST_LIMITS.drawCountMax;
      if (
        zone.scope !== 'seat' ||
        !validCount ||
        starting.min !== undefined ||
        starting.max !== undefined ||
        starting.shuffle !== undefined
      ) {
        errors.push(`${label}: неверный drawFromDeck`);
      }

      return;
    }

    this.validateManualStarting(starting, label, errors);
  }

  private validateManualStarting(starting: ManifestStarting, label: string, errors: string[]): void {
    const min = starting.min ?? -1;
    const max = starting.max ?? -1;
    if (
      !Number.isInteger(min) ||
      !Number.isInteger(max) ||
      min < 0 ||
      max < min ||
      max > MANIFEST_LIMITS.manualMax ||
      starting.count !== undefined ||
      starting.shuffle !== undefined
    ) {
      errors.push(`${label}: неверные границы manual`);
    }
  }

  private validateTypes(manifest: RuleSetManifest, errors: string[]): void {
    if (manifest.types.length === 0 || manifest.types.length > MANIFEST_LIMITS.types) {
      errors.push('Число типов вне допустимых границ');
    }

    const codes = new Set<string>();
    for (const type of manifest.types) {
      if (!MANIFEST_CODE_PATTERN.test(type.code)) errors.push(`Неверный код типа: ${type.code}`);
      if (codes.has(type.code)) errors.push(`Дубль типа: ${type.code}`);
      codes.add(type.code);
      this.validateTitle(type.title, `типа ${type.code}`, errors);
      this.validateTypeFields(type, errors);
    }

    this.validateFieldCompatibility(manifest.types, errors);
  }

  private validateTypeFields(type: ManifestType, errors: string[]): void {
    if (type.fields.length === 0 || type.fields.length > MANIFEST_LIMITS.fieldsPerType) {
      errors.push(`Число полей типа ${type.code} вне границ`);
    }

    const fieldCodes = new Set<string>();
    for (const field of type.fields) {
      this.validateField(field, type.code, errors);
      if (fieldCodes.has(field.code)) errors.push(`Дубль поля ${type.code}.${field.code}`);
      fieldCodes.add(field.code);
    }

    this.validateLayout(type, fieldCodes, errors);
  }

  private validateField(field: ManifestField, typeCode: string, errors: string[]): void {
    const label = `поля ${typeCode}.${field.code}`;
    if (!MANIFEST_CODE_PATTERN.test(field.code)) errors.push(`Неверный код ${label}`);
    this.validateTitle(field.title, label, errors);
    if (!CARD_FIELD_TYPES.includes(field.type)) errors.push(`Неизвестный тип ${label}`);
  }

  private validateLayout(type: ManifestType, fieldCodes: Set<string>, errors: string[]): void {
    if (type.layout.length === 0 || type.layout.length > MANIFEST_LIMITS.blocksPerType) {
      errors.push(`Число блоков типа ${type.code} вне границ`);
    }

    const blocks = new Set<string>();
    const placed = new Set<string>();
    for (const block of type.layout) {
      this.validateBlock(block, type, blocks, fieldCodes, placed, errors);
    }

    for (const fieldCode of fieldCodes) {
      if (!placed.has(fieldCode)) errors.push(`Поле ${type.code}.${fieldCode} не размещено в раскладке`);
    }
  }

  private validateBlock(
    block: ManifestLayoutBlock,
    type: ManifestType,
    blocks: Set<string>,
    fieldCodes: Set<string>,
    placed: Set<string>,
    errors: string[],
  ): void {
    if (!CARD_LAYOUT_BLOCKS.includes(block.block)) errors.push(`Неизвестный блок ${block.block}`);
    if (blocks.has(block.block)) errors.push(`Дубль блока ${type.code}.${block.block}`);
    blocks.add(block.block);
    if (block.fields.length === 0 && !EMPTY_LAYOUT_BLOCKS.includes(block.block)) {
      errors.push(`Пустой блок ${type.code}.${block.block}`);
    }

    for (const fieldCode of block.fields) {
      if (!fieldCodes.has(fieldCode)) errors.push(`Неизвестное поле ${fieldCode} в блоке ${block.block}`);
      else if (placed.has(fieldCode)) errors.push(`Поле ${fieldCode} размещено дважды`);
      placed.add(fieldCode);
      const field = type.fields.find((entry) => entry.code === fieldCode);
      if (field && !this.isBlockCompatible(block.block, field.type)) {
        errors.push(`Тип поля ${fieldCode} несовместим с блоком ${block.block}`);
      }
    }
  }

  private isBlockCompatible(block: ManifestLayoutBlock['block'], fieldType: ManifestField['type']): boolean {
    return CARD_BLOCK_FIELD_TYPES[block]?.includes(fieldType) ?? false;
  }

  private validateFieldCompatibility(types: ManifestType[], errors: string[]): void {
    const byCode = new Map<string, ManifestField>();
    for (const type of types) {
      for (const field of type.fields) {
        const existing = byCode.get(field.code);
        if (!existing) {
          byCode.set(field.code, field);
          continue;
        }

        if (existing.type !== field.type || existing.title !== field.title) {
          errors.push(`Несовместимые объявления поля ${field.code}`);
        }
      }
    }
  }

  private validateTokenTypes(manifest: RuleSetManifest, errors: string[]): void {
    if (manifest.tokenTypes.length > MANIFEST_LIMITS.tokenTypes) errors.push('Слишком много типов жетонов');
    const codes = new Set<string>();
    for (const tokenType of manifest.tokenTypes) {
      this.validateTokenType(tokenType, codes, errors);
    }
  }

  private validateTokenType(tokenType: ManifestTokenType, codes: Set<string>, errors: string[]): void {
    if (tokenType.code.trim() === '' || tokenType.code.length > MANIFEST_LIMITS.tokenCodeMaxLength) {
      errors.push(`Неверный код жетона: ${tokenType.code}`);
    }

    if (codes.has(tokenType.code)) errors.push(`Дубль жетона: ${tokenType.code}`);
    codes.add(tokenType.code);
    this.validateTitle(tokenType.title, `жетона ${tokenType.code}`, errors);
  }

  private validateTitle(title: string, label: string, errors: string[]): void {
    if (title.trim() === '' || title.trim().length > MANIFEST_LIMITS.titleMaxLength) {
      errors.push(`Неверное название ${label}`);
    }
  }
}
