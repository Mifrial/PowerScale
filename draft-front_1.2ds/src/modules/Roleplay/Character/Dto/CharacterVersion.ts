import type { CharacteristicValue } from '@/modules/Roleplay/Character/Dto/CharacteristicValue';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { CharacterPointsState } from '@/modules/Roleplay/Character/Dto/CharacterPointsState';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { StateFields } from '@/modules/Roleplay/Character/Dto/State/StateFields';
import type { CharacterSenseValue } from '@/modules/Roleplay/Character/Dto/CharacterSenseValue';
import type { CustomRuleEntry } from '@/modules/Roleplay/Character/Dto/CustomRuleEntry';
import type { CharacteristicPurchase } from '@/modules/Roleplay/Character/Dto/Editor/CharacteristicPurchase';
import type { SpellSourcePowerValue } from '@/modules/Roleplay/Character/Dto/SpellSourcePowerValue';
import type { ItemStorageValue } from '@/modules/Roleplay/Character/Dto/ItemStorageValue';
import type { RuntimeDefenseValue } from '@/modules/Roleplay/Character/Dto/RuntimeDefenseValue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterAppearance } from '@/modules/Roleplay/Character/Dto/CharacterAppearance';

export interface CharacterVersion {
  name: string;
  shortDescription: string | null;
  fullDescription: string | null;
  spaceCode: string;
  rulesRevision: number;
  raceRuleCode: string | null;
  characteristics: CharacteristicValue[];
  resources: ResourceValue[];
  abilities: CharacterAbility[];
  points: CharacterPointsState;
  money: number;
  /** Годы персонажа (ступень возраста → ОЛ/лимит); null — возраст не выбран. */
  ageYears: number | null;
  /** Рост персонажа в ипари; null — среднее расы (старые версии). */
  height?: DimensionalNumberValue | null;
  /**
   * Как персонаж выглядит на карте: манекен с цветом или набор кадров.
   * Нет поля или null — старый лист, внешность считается по id.
   */
  appearance?: CharacterAppearance | null;
  inventory: InventoryItem[];
  states: CharacterStateValue[];
  /** Эффективная проекция состояний: считается PHP и сервером, в mock — локально. */
  stateFields?: StateFields;
  senses: CharacterSenseValue[];
  /**
   * Кастомные правила («Уникальные правила»): текстовые записи, выданные ведущим «на ходу».
   * Не привязаны к правилу ревизии, поэтому переносятся миграцией как есть (спред версии)
   * и не резолвятся в листе/чатах/бюджетах. Старые версии — без поля.
   */
  customRules?: CustomRuleEntry[];
  /**
   * Лимиты создания (null — лимит не задан). Сохраняются, чтобы edit восстанавливал
   * бюджеты ОС/денег (ОЛ — из возраста, ОР — points.orTotal). Старые версии — без поля.
   */
  budgets?: { osTotal: number | null; moneyBudget: number | null };
  ethnicityCode?: string | null;
  ethnicityText?: string | null;
  nativeLanguageCode?: string | null;
  nativeLanguageText?: string | null;
  /** Закупки PHP-листа; нет в мок-версии. Нужны, чтобы edit не восстанавливал ступени по базе. */
  characteristicPurchases?: CharacteristicPurchase[];
  /** Эффективная мощь источников, посчитанная сервером (`sheet.sourcePowers`). */
  sourcePowers?: SpellSourcePowerValue[];
  /** Предметы-хранилища магии: предел мощи, Объём и текущая мана (`sheet.items`). */
  items?: ItemStorageValue[];
  /** Временные слои защиты от поддерживаемых заклинаний (`sheet.runtimeDefense`). */
  runtimeDefense?: RuntimeDefenseValue[];
}
