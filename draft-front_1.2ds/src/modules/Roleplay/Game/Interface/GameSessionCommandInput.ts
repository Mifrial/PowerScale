import type { ComputedRef, Ref } from 'vue';
import type { GameCombatPanelActions } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelActions';
import type { GameCombatPanelModel } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatPanelModel';
import type { GameSceneSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneSummary';
import type { GameSceneWorkspaceHandle } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneWorkspaceHandle';
import type { SessionPanelId } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelId';
import type { SessionPanelLayout } from '@/modules/Roleplay/Game/Dto/Session/SessionPanelLayout';

/** Входные данные команд рейла игровой оболочки. */
export interface GameSessionCommandInput {
  combatModel: GameCombatPanelModel;
  combatActions: GameCombatPanelActions;
  scenes: Ref<GameSceneSummary[]>;
  sceneId: Ref<number | null>;
  panelLayout: ComputedRef<SessionPanelLayout[]>;
  /** Рабочая область сцены: режим действий читается у неё, а не хранится в рейле. */
  sceneWorkspace: Ref<GameSceneWorkspaceHandle | null>;
  scenesBusy: Readonly<Ref<boolean>>;
  previewActive: Readonly<Ref<boolean>>;
  openManager: () => void;
  /** Окно набора карт игры: папки, текущая карта и выбор для себя. */
  openMapManager: () => void;
  /** Единый блок участников сцены и боя. */
  openParticipants: () => void;
  /** Личные настройки вида сцены: анимации и разрешение карты. */
  openSceneViewSettings: () => void;
  startScene: () => void;
  /** Завершить бой из рейла: тот же сценарий, что кнопка в шкале. */
  endBattle: () => Promise<void>;
  returnToCurrent: () => void;
  /** Оверлей на весь экран: состояние нужно заголовку и иконке команды. */
  fullscreen: Readonly<Ref<boolean>>;
  toggleFullscreen: () => void;
  togglePanel: (id: SessionPanelId) => void;
}
