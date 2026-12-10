import type { CharacterAbility } from '@/modules/Roleplay/Character/Dto/CharacterAbility';
import type { CharacteristicPurchase } from '@/modules/Roleplay/Character/Dto/Editor/CharacteristicPurchase';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { InventoryItem } from '@/modules/Roleplay/Character/Dto/InventoryItem';
import type { ResourceValue } from '@/modules/Roleplay/Character/Dto/ResourceValue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { CharacterAppearance } from '@/modules/Roleplay/Character/Dto/CharacterAppearance';

/**
 * Рабочие «выборы» редактора персонажа — источник истины, из них выводится CharacterVersion
 * (фронт — активные расчёты, ТР §7). В отличие от версии, хранит выборы (расу, покупки
 * характеристик, способности с уровнями), а не вычисленные итоги.
 */
export interface CharacterBuild {
  name: string;
  shortDescription: string | null;
  fullDescription: string | null;
  spaceId: number;
  spaceCode: string;
  rulesRevision: number;
  raceRuleCode: string | null;
  /** Закупки характеристик (режим purchased расы). */
  characteristicPurchases: CharacteristicPurchase[];
  abilities: CharacterAbility[];
  resources: ResourceValue[];
  inventory: InventoryItem[];
  states: CharacterStateValue[];
  money: number;
  ageYears: number | null;
  /** Выбранный рост в ипари; null — среднее расы. */
  height?: DimensionalNumberValue | null;
  /** Внешность на карте; null — считать по id листа (старые черновики). */
  appearance?: CharacterAppearance | null;
  olTotal: number;
  ethnicityCode?: string | null;
  ethnicityText?: string | null;
  nativeLanguageCode?: string | null;
  nativeLanguageText?: string | null;
}
