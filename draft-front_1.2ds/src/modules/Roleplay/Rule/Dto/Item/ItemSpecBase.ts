import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { AdvantageModifier } from '@/modules/Roleplay/Rule/Dto/AdvantageModifier';
import type { ItemCheckAdvantage } from '@/modules/Roleplay/Rule/Dto/Item/ItemCheckAdvantage';
import type { ItemHandsSpec } from '@/modules/Roleplay/Rule/Dto/Item/ItemHandsSpec';
import type { Grant } from '@/modules/Roleplay/Rule/Dto/Ability/Grant';
import type { SpellCastEffect } from '@/modules/Roleplay/Rule/Dto/Ability/SpellCastEffect';

/** Общие поля предмета (не подтип-специфичные). */
export interface ItemSpecBase {
  category: 'money' | 'equipment' | 'other';
  cost_gm: number | null;
  weight: DimensionalNumberValue | null;
  special_rule_codes: string[];
  innate?: boolean;
  /** Группа предмета (варианты одного предмета: тиры артефактов по силе кристалла). */
  group_code?: string | null;
  /** Семья оружия (правило weapon_family): группа владения «Владения оружием». У оружия/щитов. */
  proficiency_family_code?: string | null;
  /** Проводник магии (золото и аналоги): величина свойства, null/0 — нет. */
  magic_conductor?: number | null;
  /** Помехи/преимущества предмета (от инструмента и т.п.) — вклады по источнику. */
  advantages?: AdvantageModifier[];
  /** Помехи на проверки характеристик (шлем → внимательность); источник — сам предмет. */
  check_advantages?: ItemCheckAdvantage[];
  /** Слоты рук: min/max покоя и опционально занятость на действии. */
  occupy_hands?: ItemHandsSpec;
  /** Гранты надетого предмета (плоский список, без блоков уровня). */
  grants?: Grant[];
  /** Предмет является снарядом (стрела, болт, пуля). */
  projectile?: boolean;
  /** Показывать строку в инвентаре; по умолчанию true. */
  inventory_visible?: boolean;
  /** Ёмкость маны без блока `storage`; 0/нет — предмет не хранит ману. */
  mana_capacity?: number;
  /** Эффекты магического инструмента. */
  spell_effects?: SpellCastEffect[];
}
