import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/** Подсказка «процесс ждёт продолжения» в боевой панели. */
export interface ProcessContinueHint {
  /** Чей процесс ждёт выбора следующего шага. */
  entityKey: CombatEntityKey;
  text: string;
  actionLabel: string;
}
