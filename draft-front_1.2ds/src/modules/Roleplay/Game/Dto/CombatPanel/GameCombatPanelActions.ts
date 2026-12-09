import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { ReactionOffer } from '@/modules/Roleplay/Game/Dto/ReactionOffer';
import type { ReactionSubmit } from '@/modules/Roleplay/Game/Service/StrikeReactionService';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { AttackAction } from '@/modules/Roleplay/Game/Dto/AttackAction';
import type { ActionLaunchHint } from '@/modules/Roleplay/Game/Dto/ActionLaunchHint';
import type { ProcessActionContext } from '@/modules/Roleplay/Game/Dto/ProcessActionContext';
import type { GamePhpSpellCastPayload } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastPayload';
import type { GamePhpStrikeAwaitingOption } from '@/modules/Roleplay/Game/Dto/GamePhpStrikeAwaiting';
import type { GameSceneEffectRequest } from '@/modules/Roleplay/Game/Dto/Scene/GameSceneEffectRequest';

/** Обработчики боевой панели: панель только вызывает их, не зная об API и сторах. */
export interface GameCombatPanelActions {
  load: () => Promise<void>;
  startSession: () => Promise<void>;
  stopSession: () => Promise<void>;
  openCheckLaunch: () => Promise<void>;
  openNewCheck: () => void;
  /** Проверка от лица фигуры по цели клика: другой — совместная, сам — одиночная. */
  openCheckFor: (actorKey: CombatEntityKey, targetKey: CombatEntityKey) => Promise<void>;
  openActionLaunch: () => Promise<void>;
  openAttackLaunch: () => Promise<void>;
  /** Атака от лица фигуры по цели клика: цель подставляется в окно. */
  openAttackFor: (actorKey: CombatEntityKey, targetKey: CombatEntityKey) => Promise<void>;
  openSpellLaunch: () => Promise<void>;
  /** Сотворение от лица фигуры по цели клика. */
  openSpellFor: (actorKey: CombatEntityKey, targetKey: CombatEntityKey) => Promise<void>;
  openReactionFromMenu: () => void;
  toggleQuickRoll: (entityKey: string, ruleCode: string) => Promise<void>;
  onOpenCard: (entityKey: string) => Promise<void>;
  onCloseCard: () => void;
  onContinueProcess: (entityKey: CombatEntityKey) => void;
  onOverlayChanged: () => void;
  onStrikeRefresh: () => Promise<void>;
  onInitiativeParticipants: (keys: string[]) => void;
  onInitiativeRuntimeProjections: (projections: GameRuntimeEntityProjection[]) => void;
  onProcessAborted: (payload: { entityKey: CombatEntityKey; name: string }) => void;
  continueNotifiedProcess: () => void;
  onCheckClosed: (open: boolean) => void;
  onCheckOfferBound: (offerId: number | null) => void;
  refreshPendingOffers: () => Promise<void>;
  onActionClosed: (open: boolean) => void;
  onLaunchProcessStep: (payload: ProcessActionContext & { attack: AttackOverview }) => Promise<void>;
  onAttackClosed: (open: boolean) => void;
  onLaunchAttack: (payload: AttackAction) => Promise<void>;
  onHitClosed: (open: boolean, refresh?: boolean) => void;
  onHitSettled: () => void;
  onLaunchHit: (payload: { attackerKey: CombatEntityKey; attack: AttackOverview }) => Promise<void>;
  onAnswerPhpStrike: () => Promise<void>;
  onReactionClosed: (open: boolean) => void;
  onReactionRefused: () => void;
  onReactionSubmit: (payload: { offer: ReactionOffer; submit: ReactionSubmit }) => Promise<void>;
  chooseActualTarget: (key: string) => Promise<void>;
  refreshStrikeWindow: () => Promise<void>;
  submitManeuver: (decision?: 'keep' | 'refuse') => Promise<void>;
  onLaunchTouchCast: (payload: { attack: AttackAction; spellCast: GamePhpSpellCastPayload }) => Promise<void>;
  onLaunchInjury: () => void;
  onLaunchChargeCast: (payload: { casterKey: CombatEntityKey; sustainId: string }) => Promise<void>;
  onLaunchStateAction: (hint: ActionLaunchHint) => Promise<void>;
  /** Каст завершён: обновить карточку и листы, затем сыграть эффект сцены. */
  onSpellSettled: (effects?: GameSceneEffectRequest | null) => Promise<void>;
  refreshAfterSpellCast: () => Promise<void>;
  /** Лёгкое обновление после действия вне движения: листы и чат. */
  refreshAfterAction: () => void;
  /** Начало пакетного движения: фоновые перечитывания боя на паузе. */
  beginMovement: () => void;
  /** Конец движения: один раз перечитывает листы и чат. */
  endMovement: () => Promise<void>;
  setSaturationDialogOpen: (open: boolean) => void;
  setSpellOpen: (open: boolean) => void;
  setInjuryOpen: (open: boolean) => void;
  setManeuverOption: (option: GamePhpStrikeAwaitingOption | null) => void;
  clearProcessNotice: () => void;
  /** Проверяемая сцена: движение с карты, карточки движения в окне скрыты. */
  setMovementFromMap: (active: boolean) => void;
}
