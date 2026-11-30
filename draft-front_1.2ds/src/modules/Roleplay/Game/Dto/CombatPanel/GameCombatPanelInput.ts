import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';

/** Входные данные боевой панели: prop'ы вкладки и адрес топбара для кнопок сессии. */
export interface GameCombatPanelInput {
  active: boolean;
  detail: GameDetail;
  canEdit: boolean;
  topbarTarget?: string | null;
}
