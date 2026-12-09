import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GamePhpSpellCastResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastResult';

/**
 * Ключи фигур, по которым каст привязывает эффект сцены.
 *
 * Сервер отдаёт одиночную цель в `target`, а `targets` держит пустым списком.
 * Пустой список — это «список не заполняли», а не «целей нет»: без отката на
 * `target` эффект по цели молча пропускался.
 *
 * @param result Ответ каста.
 *
 * @returns Ключи целей в порядке ответа; пусто — эффекту некуда бить.
 */
export function sceneEffectTargetKeys(result: GamePhpSpellCastResult): CombatEntityKey[] {
  const rows =
    result.targets !== null && result.targets !== undefined && result.targets.length > 0
      ? result.targets
      : result.target === null || result.target === undefined
        ? []
        : [result.target];

  return rows.map((row) => `${row.type}:${row.id}` as CombatEntityKey);
}
