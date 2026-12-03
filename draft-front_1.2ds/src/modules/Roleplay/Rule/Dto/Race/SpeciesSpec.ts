import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { AgeRange } from '@/modules/Roleplay/Rule/Dto/Race/AgeRange';
import type { BodyItemOverride } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import type { RaceHeight } from '@/modules/Roleplay/Rule/Dto/Race/RaceHeight';

/** Вид/Подвид (type='species') — узел дерева рас; контента не несёт, кроме наследуемых способностей. */
export interface SpeciesSpec {
  parent_race_code: string | null;
  abilities: RaceAbilityRef[];
  /** Таблица «годы → ступень возраста» (тип правила 'age'); наследуется расами по parent_race_code. */
  age_years?: AgeRange[];
  /**
   * Шаблон тела. Нет ключа — наследовать (у корня действует `humanoid`);
   * null — отключить; строка — код шаблона.
   */
  body_plan_code?: string | null;
  /** Отклонения от шаблона: 0 убирает предмет, число заменяет количество. */
  body_item_overrides?: BodyItemOverride[];
  /** Диапазон роста вида; раса может переопределить. */
  height?: RaceHeight | null;
}
