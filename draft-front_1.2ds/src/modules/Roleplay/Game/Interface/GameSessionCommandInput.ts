import type { ComputedRef, Ref } from 'vue';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';
import type { SessionPanelLayout } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelLayout';

/** Входные данные команд рейла игровой оболочки. */
export interface GameSessionCommandInput {
  combatModel: GameCombatPanelModel;
  combatActions: GameCombatPanelActions;
  scenes: Ref<GameSceneSummary[]>;
  sceneId: Ref<number | null>;
  panelLayout: ComputedRef<SessionPanelLayout[]>;
  selectScene: (scene: GameSceneSummary) => void;
  makeCurrent: () => void;
  toggleRoof: () => void;
  togglePanel: (id: SessionPanelId) => void;
}
