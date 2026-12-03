import type { RaceCharacteristic } from '@/modules/Roleplay/Rule/Dto/Race/RaceCharacteristic';
import type { RaceAbilityRef } from '@/modules/Roleplay/Rule/Dto/Race/RaceAbilityRef';
import type { BodyItemOverride } from '@/modules/Roleplay/Rule/Dto/Race/BodyPlanSpec';
import type { RaceHeight } from '@/modules/Roleplay/Rule/Dto/Race/RaceHeight';

/** Раса (type='race') — играбельная, терминальная точка цепочки Вид → … → Раса. */
export interface RaceSpec {
  parent_race_code: string | null;
  cost_os: number;
  characteristics: RaceCharacteristic[];
  abilities: RaceAbilityRef[];
  /**
   * Шаблон тела. Нет ключа — наследовать (у корня действует `humanoid`);
   * null — отключить; строка — код шаблона.
   */
  body_plan_code?: string | null;
  /** Отклонения от шаблона: 0 убирает предмет, число заменяет количество. */
  body_item_overrides?: BodyItemOverride[];
  /** Диапазон роста расы; без ключа наследуется от вида. */
  height?: RaceHeight | null;
}
