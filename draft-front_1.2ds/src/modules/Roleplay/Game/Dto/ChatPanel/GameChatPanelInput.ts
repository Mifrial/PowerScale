import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameCombatBridge } from '@/modules/Roleplay/Game/Dto/ChatPanel/GameCombatBridge';

/** Входные данные чатового композабла: prop'ы вкладки и мост к общим данным боя. */
export interface GameChatPanelInput {
  active: boolean;
  detail: GameDetail;
  canEdit: boolean;
  combat: GameCombatBridge;
}
