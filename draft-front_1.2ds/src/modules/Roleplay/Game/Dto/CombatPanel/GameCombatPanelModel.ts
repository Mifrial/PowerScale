import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { Rule } from '@/modules/Roleplay/Rule/Dto/Rule';
import type { Mechanic } from '@/modules/Roleplay/Mechanic/Dto/Mechanic';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { CharacterModerationProjection } from '@/modules/Roleplay/Game/Dto/CharacterModerationProjection';
import type { GamePhpBattleMark } from '@/modules/Roleplay/Game/Dto/GamePhpBattleMark';
import type { GamePhpPendingSpellCast } from '@/modules/Roleplay/Game/Dto/GamePhpPendingSpellCast';
import type {
  GamePhpStrikeAwaiting,
  GamePhpStrikeAwaitingOption,
} from '@/modules/Roleplay/Game/Dto/GamePhpStrikeAwaiting';
import type { GamePhpOpenStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenStrike';
import type { GamePhpManeuver } from '@/modules/Roleplay/Game/Dto/GamePhpManeuver';
import type { GamePhpOpenWideStrike } from '@/modules/Roleplay/Game/Dto/GamePhpOpenWideStrike';
import type { ConcomitantRider } from '@/modules/Roleplay/Game/Dto/ConcomitantRider';
import type { GamePhpSpellCastPayload } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastPayload';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { ReactionOffer } from '@/modules/Roleplay/Game/Dto/ReactionOffer';
import type { AttackOverview } from '@/modules/Roleplay/Character/Dto/Overview/AttackOverview';
import type { ActionLaunchHint } from '@/modules/Roleplay/Game/Dto/ActionLaunchHint';
import type { AttackAction } from '@/modules/Roleplay/Game/Dto/AttackAction';
import type { ProcessActionContext } from '@/modules/Roleplay/Game/Dto/ProcessActionContext';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { SpellCastLaunchContext } from '@/modules/Roleplay/Game/Dto/Spell/SpellCastLaunchContext';
import type { SpellTargetKind } from '@/modules/Roleplay/Game/Service/SpellTargetAvailabilityService';
import type { StrikeManeuverOption } from '@/modules/Roleplay/Game/Service/StrikeManeuverService';
import type { GameCombatStrikeHint } from '@/modules/Roleplay/Game/Dto/CombatPanel/GameCombatStrikeHint';
import type { ProcessContinueHint } from '@/modules/Roleplay/Game/Dto/ProcessContinueHint';
import type { ISpatialResolver } from '@/modules/Roleplay/Game/Interface/ISpatialResolver';

/** Готовые данные боевой панели: шкала инициативы, карточка, статусы и окна диалогов. */
export interface GameCombatPanelModel {
  gameId: number;
  chatId: number | null;
  spaceId: number;
  rulesRevision: number;
  canEdit: boolean;
  canWriteStrike: boolean;
  currentUserId: number | null;
  userNames: Record<number, string>;
  sessionRunning: boolean;

  showStartGame: boolean;
  showStopSession: boolean;
  statusUpdating: boolean;
  statusNotice: string | null;
  statusError: string | null;
  loadError: string | null;
  actionableOfferCount: number;
  hasReaction: boolean;
  reactionLabel: string;
  maneuverHintOptions: StrikeManeuverOption[];
  /** Процесс текущего участника ждёт выбора следующего шага. */
  processAwaitingHint: ProcessContinueHint | null;
  /** Открытый удар ждёт ответа защиты, а окно закрыто. */
  strikeAwaitingHint: GameCombatStrikeHint | null;
  pendingSpellCast: GamePhpPendingSpellCast | null;
  pendingSpellCastName: string;
  canResolvePendingSpell: boolean;
  saturationDialogOpen: boolean;

  eligibleMemberships: GameCharacterMembership[];
  memberships: GameCharacterMembership[];
  npcs: GameNpc[];
  moderationByCharacterId: Record<number, CharacterModerationProjection>;
  revisionRules: Rule[];
  mechanics: Mechanic[];
  runtimeByKey: Record<CombatEntityKey, GameRuntimeEntityProjection>;
  quickRolls: Record<string, string[]>;
  liveSheetByKey: Record<string, CharacterVersion>;
  /** Скорость участников боя из getBattleSheets по ключам. */
  currentSpeedByKey: Record<string, CurrentSpeed>;
  /** Проверяемая сцена: движение идёт с карты, карточки движения скрыты. */
  movementFromMap: boolean;
  processSessionsByEntity: Record<CombatEntityKey, ProcessSession>;
  /** Живые сопутствующие действия участников боя. */
  concomitantByKey: Record<string, ConcomitantRider[]>;
  battleMarks: GamePhpBattleMark[];
  overlayRevision: number;
  battleRevision: number;
  activeSpeakerKey: string | null;
  initiativeKeys: CombatEntityKey[];

  cardOpen: boolean;
  cardKey: CombatEntityKey | null;
  checkOpen: boolean;
  /** Преднастроенная пара проверки из меню фигуры; null — обычный запуск. */
  checkInitiatorKey: CombatEntityKey | null;
  checkOpponentKey: CombatEntityKey | null;
  actionOpen: boolean;
  attackOpen: boolean;
  hitOpen: boolean;
  injuryOpen: boolean;
  spellOpen: boolean;
  reactionOpen: boolean;
  reactionBusy: boolean;
  reactionError: string | null;
  reactionOptions: ReactionOffer[];
  actualTargetWindow: {
    key: string | null;
    options: GamePhpStrikeAwaiting['options'];
    covererNames: string[];
  } | null;
  maneuverWindow: { entry: GamePhpStrikeAwaiting; attack: GamePhpManeuver | null } | null;
  maneuverOption: GamePhpStrikeAwaitingOption | null;
  actionLaunchHint: ActionLaunchHint | null;
  attackActorKey: CombatEntityKey | null;
  hitAttackerKey: CombatEntityKey | null;
  hitAttack: AttackOverview | null;
  attackAction: AttackAction | null;
  resumeOffer: CheckOffer | null;
  hitResumeOffer: CheckOffer | null;
  hitResumePhpStrike: boolean;
  openWideStrike: GamePhpOpenWideStrike | null;
  phpOpenStrike: GamePhpOpenStrike | null;
  hitPhpDefenderKey: CombatEntityKey | null;
  hitPhpSpellCast: GamePhpSpellCastPayload | null;
  processActionContext: ProcessActionContext | null;
  spellCasterKey: CombatEntityKey | null;
  spellLaunchContext: SpellCastLaunchContext;
  /** Тип цели, по которой кликнули: окно фильтрует заклинания под неё. */
  spellTargetKind: SpellTargetKind | null;

  ensureSessionForInitiative: (participantKeys?: CombatEntityKey[]) => Promise<void>;
  ensureRuntimeProjection: (key: CombatEntityKey) => Promise<void>;
  ensureRuntimeProjectionsForInitiative: (keys: string[]) => Promise<void>;
  maneuverOptionLabel: (option: GamePhpStrikeAwaitingOption) => string;
  strikeActorName: (type: string, id: number) => string;
  /** Есть ли у лица заклинание под цель: себя или другую фигуру. */
  canCastSpellAt: (casterKey: CombatEntityKey, targetKey: CombatEntityKey) => boolean;
  /** Можно ли говорить от лица фигуры. */
  canActAs: (key: string) => boolean;
  setActiveSpeakerKey: (key: string | null) => void;
  /** Дистанция удара по сцене: null — сцены нет, дистанция ручная. */
  spatialResolver: ISpatialResolver | null;
}
