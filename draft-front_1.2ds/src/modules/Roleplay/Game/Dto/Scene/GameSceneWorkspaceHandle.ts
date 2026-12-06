import type { GameSceneChangeRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneChangeRequest';
import type { GameScenePhase } from '@/modules/Roleplay/Game/Enum/GameScenePhase';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameSceneActorSummary } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneActorSummary';

/** Режим работы с фигурами сцены. */
export type GameSceneActionMode = 'select' | 'move';

/** Публичные действия и состояние рабочей области сцены, доступные оболочке через ref. */
export interface GameSceneWorkspaceHandle {
  requestSceneChange: (request: GameSceneChangeRequest) => void;
  setActionMode: (mode: GameSceneActionMode) => void;
  /** Открыть диалог старта: состав, предупреждения, затем расстановка. */
  requestStart: () => void;
  /** Перечитать сцену после внешней команды. */
  reload: () => Promise<void>;
  /** Открыть единый блок участников: добавление, снятие и постановка на поле. */
  openParticipants: () => void;
  /** Открыть личные настройки вида: анимации и разрешение карты. */
  openViewSettings: () => void;
  /** Показать ходящего: его этаж, крышу и место в кадре; масштаб не меняет. */
  followTurn: (key: CombatEntityKey | null) => void;
  /** Показать ходящего и, если сервер разрешает, выдать управление. */
  focusTurn: (key: CombatEntityKey | null) => boolean;
  /** Сцена и фигуры реально загружены: можно фокусировать ход. */
  readonly loaded: boolean;
  /** Выбрать фигуру для управления, если сервер разрешает ей движение. */
  selectPieceForControl: (pieceId: number) => void;
  /** Можно ли повернуть фигуру на месте: есть карточка и нет маршрута. */
  canTurnPiece: (pieceId: number) => boolean;
  /** Включить кольцо взгляда у фигуры для платного поворота. */
  beginTurn: (pieceId: number) => void;
  /** Данные фигуры под кликом: для меню действий оболочки. */
  describeActor: (actorId: number, screen: { clientX: number; clientY: number }) => GameSceneActorSummary | null;
  /** Текущий режим действий: выделение или перенос фигур. */
  readonly actionMode: GameSceneActionMode;
  /** Выбранная фигура в терминах боя: от неё открываются действия. */
  readonly selectedCombatKey: CombatEntityKey | null;
  /** Перенос доступен только при выделенной фигуре. */
  readonly canMove: boolean;
  readonly phase: GameScenePhase | null;
  readonly phaseLabel: string;
  /** Сцена, реально загруженная в область: может отставать от выбранной при загрузке. */
  readonly sceneId: number | null;
}
