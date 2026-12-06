import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';

/** Текущий ход шкалы инициативы: кого показывать и по какому ходу. */
export interface GameActiveTurn {
  key: CombatEntityKey;
  /** Числовой бой PHP; в mock — null, подпись строится по gameId. */
  battleId: number | null;
  round: number;
  activeIndex: number;
}
