import { DimensionalNumber } from '@/modules/Core/Engine/Value/DimensionalNumber';
import type { CharacteristicOverview } from '@/modules/Roleplay/Character/Dto/Overview/CharacteristicOverview';
import type { ItemStorageValue } from '@/modules/Roleplay/Character/Dto/ItemStorageValue';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';

const MAGIC_POWER_CODE = 'magic-power';

/**
 * Источник-хранилище как магическая мощь: кристалл даёт свою Предельную мощь,
 * поэтому на карточке он показывается тем же чипом, что и характеристики.
 */
export class MagicSourcePowerService {
  /** Синтетическая характеристика «Магическая мощь» из строки `sheet.items`. */
  characteristicOf(source: ItemStorageValue, rules: Rule[]): CharacteristicOverview {
    const rule = rules.find((entry) => entry.code === MAGIC_POWER_CODE);
    const label = DimensionalNumber.from(source.maxPower).toString();

    return {
      ruleCode: MAGIC_POWER_CODE,
      name: rule?.name ?? 'Магическая мощь',
      shortName: null,
      base: source.maxPower,
      baseLabel: label,
      value: source.maxPower,
      valueLabel: label,
      delta: 0,
      href: null,
      isResolved: true,
      group: 'magic',
      subtitle: null,
      modifiers: [],
      conditionalModifiers: [],
      derived: null,
    };
  }

  /**
   * Плашка чистого накопителя: показывает ману, а не «Магическую мощь».
   *
   * У строки `isSource: false` нет мощи; значение — текущая и предельная мана.
   */
  storageCharacteristicOf(source: ItemStorageValue, rules: Rule[]): CharacteristicOverview {
    const label = `${source.mana} / ${source.manaMax}`;
    const zero = { base: 0, size: 0 };

    return {
      ruleCode: source.ruleCode,
      name: this.sourceName(source, rules),
      shortName: null,
      base: zero,
      baseLabel: label,
      value: zero,
      valueLabel: label,
      delta: 0,
      href: null,
      isResolved: true,
      group: 'magic',
      subtitle: 'Накопитель маны',
      modifiers: [],
      conditionalModifiers: [],
      derived: null,
    };
  }

  /** Имя предмета-хранилища. */
  sourceName(source: ItemStorageValue, rules: Rule[]): string {
    return rules.find((entry) => entry.code === source.ruleCode)?.name ?? source.ruleCode;
  }
}
