import type { BestiaryPackAttachment } from '@/modules/Roleplay/Game/Dto/BestiaryPackAttachment';
import type { BestiaryPackCompatibility } from '@/modules/Roleplay/Game/Dto/BestiaryPackCompatibility';
import type { Game } from '@/modules/Roleplay/Game/Dto/Game';
import type { GameDetail } from '@/modules/Roleplay/Game/Dto/GameDetail';
import type { GameStateSnapshot } from '@/modules/Roleplay/Game/Dto/GameStateSnapshot';
import type { GameLifecycleCommand } from '@/modules/Roleplay/Game/Dto/GameLifecycleCommand';
import type { GameLifecycleResult } from '@/modules/Roleplay/Game/Dto/GameLifecycleResult';
import type { GameCombatCommand } from '@/modules/Roleplay/Game/Dto/GameCombatCommand';
import type { GameAuthoritativeCommandResult } from '@/modules/Roleplay/Game/Dto/GameAuthoritativeCommandResult';
import type { GameRuntimeMutationCommand } from '@/modules/Roleplay/Game/Dto/GameRuntimeMutationCommand';
import type { GameMember } from '@/modules/Roleplay/Game/Dto/GameMember';
import type { CreateGameData } from '@/modules/Roleplay/Game/Dto/CreateGameData';
import type { CreateGameWithSpaceData } from '@/modules/Roleplay/Game/Dto/CreateGameWithSpaceData';
import type { UpdateGameMemberData } from '@/modules/Roleplay/Game/Dto/UpdateGameMemberData';
import type { GameCharacterMembership } from '@/modules/Roleplay/Game/Dto/GameCharacterMembership';
import type { GameInvitation } from '@/modules/Roleplay/Game/Dto/GameInvitation';
import type { GameModerationAction } from '@/modules/Roleplay/Game/Enum/GameModerationAction';
import type { GameCharacterModerationAction } from '@/modules/Roleplay/Game/Enum/GameCharacterModerationAction';
import type { GameMemberRole } from '@/modules/Roleplay/Game/Enum/GameMemberRole';
import type { GameNpc } from '@/modules/Roleplay/Game/Dto/GameNpc';
import type { GameNpcRef } from '@/modules/Roleplay/Game/Dto/GameNpcRef';
import type { CreateNpcData } from '@/modules/Roleplay/Game/Dto/CreateNpcData';
import type { UpdateNpcData } from '@/modules/Roleplay/Game/Dto/UpdateNpcData';
import type { NpcMassTranslateBatch } from '@/modules/Roleplay/Game/Dto/NpcMassTranslateBatch';
import type { NpcTranslationPreview } from '@/modules/Roleplay/Game/Dto/NpcTranslationPreview';
import type { SheetVisibility } from '@/modules/Roleplay/Character/Dto/SheetVisibility';
import type { CharacterGameContext } from '@/modules/Roleplay/Game/Dto/CharacterGameContext';
import type { GameLoot } from '@/modules/Roleplay/Game/Dto/GameLoot';
import type { CreateLootData } from '@/modules/Roleplay/Game/Dto/CreateLootData';
import type { DistributeLootData } from '@/modules/Roleplay/Game/Dto/DistributeLootData';
import type { GameJoinRequest } from '@/modules/Roleplay/Game/Dto/GameJoinRequest';
import type { CharacterVersion } from '@/modules/Roleplay/Character/Dto/CharacterVersion';
import type { GameInitiative } from '@/modules/Roleplay/Game/Dto/GameInitiative';
import type { Chronicle } from '@/modules/Roleplay/Game/Dto/Chronicle';
import type { ChronicleEntry } from '@/modules/Roleplay/Game/Dto/ChronicleEntry';
import type { CreateChronicleEntryData } from '@/modules/Roleplay/Game/Dto/CreateChronicleEntryData';
import type { UpdateChronicleEntryData } from '@/modules/Roleplay/Game/Dto/UpdateChronicleEntryData';
import type { GameActionModifier } from '@/modules/Roleplay/Game/Dto/GameActionModifier';
import type { GameCombatOverlay } from '@/modules/Roleplay/Game/Dto/GameCombatOverlay';
import type { CombatEntityKey } from '@/modules/Roleplay/Game/Dto/CombatEntityKey';
import type { CheckOffer } from '@/modules/Roleplay/Game/Dto/CheckOffer';
import type { CheckOfferProposal } from '@/modules/Roleplay/Game/Dto/CheckOfferProposal';
import type { CreateCheckOfferData } from '@/modules/Roleplay/Game/Dto/CreateCheckOfferData';
import type { CharacterStateValue } from '@/modules/Roleplay/Character/Dto/CharacterStateValue';
import type { DimensionalNumberValue } from '@/modules/Core/Engine/Dto/DimensionalNumberValue';
import type { PendingActionEffect } from '@/modules/Roleplay/Game/Dto/PendingActionEffect';
import type { ProcessSession } from '@/modules/Roleplay/Game/Dto/ProcessSession';
import type { CommittedActionSession } from '@/modules/Roleplay/Game/Dto/CommittedActionSession';
import type { ActiveSpell } from '@/modules/Roleplay/Game/Dto/Spell/ActiveSpell';
import type { GameActiveEffect } from '@/modules/Roleplay/Game/Dto/GameActiveEffect';
import type { GamePhpSustainSpellRequest } from '@/modules/Roleplay/Game/Dto/GamePhpSustainSpellRequest';
import type { GamePhpDropSpellRequest } from '@/modules/Roleplay/Game/Dto/GamePhpDropSpellRequest';
import type { GamePhpActiveSpellResult } from '@/modules/Roleplay/Game/Dto/GamePhpActiveSpellResult';
import type { GamePhpDropSpellResult } from '@/modules/Roleplay/Game/Dto/GamePhpDropSpellResult';
import type { CurrentSpeed } from '@/modules/Roleplay/Game/Dto/CurrentSpeed';
import type { GameRuntimeEntityBatchRequest } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityBatchRequest';
import type { GameRuntimeEntityBatchResult } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityBatchResult';
import type { GameRuntimeEntityProjection } from '@/modules/Roleplay/Game/Dto/GameRuntimeEntityProjection';
import type { GameNpcFolder } from '@/modules/Roleplay/Game/Dto/GameNpcFolder';
import type { GameNpcFolderListResult } from '@/modules/Roleplay/Game/Dto/GameNpcFolderListResult';
import type { GameNpcFolderCountFilter } from '@/modules/Roleplay/Game/Dto/GameNpcFolderCountFilter';
import type { GameNpcListQuery } from '@/modules/Roleplay/Game/Dto/GameNpcListQuery';
import type { MoveGameNpcToFolderData } from '@/modules/Roleplay/Game/Dto/MoveGameNpcToFolderData';
import type { ReorderGameNpcData } from '@/modules/Roleplay/Game/Dto/ReorderGameNpcData';
import type { GameNpcListResult } from '@/modules/Roleplay/Game/Dto/GameNpcListResult';
import type { SpawnBestiaryData } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryData';
import type { SpawnBestiaryResult } from '@/modules/Roleplay/Game/Dto/SpawnBestiaryResult';
import type { GameRoster } from '@/modules/Roleplay/Game/Dto/GameRoster';
import type { GameSheets } from '@/modules/Roleplay/Game/Dto/GameSheets';
import type { GameParticipantCandidateQuery } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidateQuery';
import type { GameParticipantCandidateResult } from '@/modules/Roleplay/Game/Dto/GameParticipantCandidateResult';
import type { CharacterModerationProjection } from '@/modules/Roleplay/Game/Dto/CharacterModerationProjection';
import type { GameCharacterModerationCommand } from '@/modules/Roleplay/Game/Dto/GameCharacterModerationCommand';
import type { GameCharacterModerationResult } from '@/modules/Roleplay/Game/Dto/GameCharacterModerationResult';
import type { GameBattleSheets } from '@/modules/Roleplay/Game/Dto/GameBattleSheets';
import type { GamePhpTurnResult } from '@/modules/Roleplay/Game/Dto/GamePhpTurnResult';
import type { GamePhpCheckResult } from '@/modules/Roleplay/Game/Dto/GamePhpCheckResult';
import type { GamePhpRunActionRequest } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionRequest';
import type { GamePhpRunActionResult } from '@/modules/Roleplay/Game/Dto/GamePhpRunActionResult';
import type { GamePhpSpellCastRequest } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastRequest';
import type { GamePhpSpellCastResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellCastResult';
import type { GamePhpSpellChainDistance, GamePhpSpellChainResult } from '@/modules/Roleplay/Game/Dto/GamePhpSpellChain';
import type { GameManualSheetRequest } from '@/modules/Roleplay/Game/Dto/GameManualSheetRequest';
import type { GameManualSheetResult } from '@/modules/Roleplay/Game/Dto/GameManualSheetResult';
import type { GameInitiativeRoll } from '@/modules/Roleplay/Game/Dto/GameInitiativeRoll';
import type { GameInitiativeRollRequest } from '@/modules/Roleplay/Game/Dto/GameInitiativeRollRequest';
import type { GameInitiativeRollResult } from '@/modules/Roleplay/Game/Dto/GameInitiativeRollResult';

export interface IGameApi {
  getGames(signal?: AbortSignal): Promise<Game[]>;
  getGame(id: number, signal?: AbortSignal): Promise<GameDetail>;
  createGame(data: CreateGameData, signal?: AbortSignal): Promise<GameDetail>;
  createGameWithSpace(data: CreateGameWithSpaceData, signal?: AbortSignal): Promise<GameDetail>;
  updateGame(id: number, data: CreateGameData, signal?: AbortSignal): Promise<GameDetail>;
  startGameSession(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult>;
  startGameBattle(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult>;
  endGameBattle(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult>;
  stopGameStateSession(command: GameLifecycleCommand, signal?: AbortSignal): Promise<GameLifecycleResult>;
  stopGameSession(gameId: number, signal?: AbortSignal): Promise<GameDetail>;
  getGameStateSnapshot(gameId: number, signal?: AbortSignal): Promise<GameStateSnapshot>;
  submitCombatCommand(command: GameCombatCommand, signal?: AbortSignal): Promise<GameAuthoritativeCommandResult>;
  mutateRuntimeEntity(
    command: GameRuntimeMutationCommand,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  getRuntimeEntity(
    gameId: number,
    entityKey: CombatEntityKey,
    projectionLevel: 'summary' | 'full',
    signal?: AbortSignal,
  ): Promise<GameRuntimeEntityProjection | null>;
  getRuntimeEntities(
    gameId: number,
    request: GameRuntimeEntityBatchRequest,
    signal?: AbortSignal,
  ): Promise<GameRuntimeEntityBatchResult>;
  getCharacterModerationProjections(
    gameId: number,
    characterIds: number[],
    signal?: AbortSignal,
  ): Promise<CharacterModerationProjection[]>;
  getGameCharacters(gameId: number, signal?: AbortSignal): Promise<GameCharacterMembership[]>;
  submitCharacterToGame(gameId: number, characterId: number, signal?: AbortSignal): Promise<GameCharacterMembership>;
  moderateCharacter(
    gameId: number,
    characterId: number,
    action: GameCharacterModerationAction,
    signal?: AbortSignal,
  ): Promise<GameCharacterMembership>;
  moderateCharacterCommand(
    command: GameCharacterModerationCommand,
    signal?: AbortSignal,
  ): Promise<GameCharacterModerationResult>;
  leaveGame(gameId: number, characterId: number, signal?: AbortSignal): Promise<GameCharacterMembership>;
  updateMembershipVisibility(
    gameId: number,
    characterId: number,
    visibility: SheetVisibility,
    signal?: AbortSignal,
  ): Promise<GameCharacterMembership>;
  updateCharacterGrants(
    gameId: number,
    characterId: number,
    data: { osBonus: number; orBonus: number; olBonus: number },
    signal?: AbortSignal,
  ): Promise<GameCharacterMembership>;
  submitCharacterMigration(
    gameId: number,
    characterId: number,
    version: CharacterVersion,
    expectedActualToken?: string,
    signal?: AbortSignal,
  ): Promise<GameCharacterMembership>;
  getCharacterGameContexts(characterId: number, signal?: AbortSignal): Promise<CharacterGameContext[]>;
  updateGameMember(
    gameId: number,
    userId: number,
    data: UpdateGameMemberData,
    signal?: AbortSignal,
  ): Promise<GameMember>;
  addGameMember(gameId: number, userId: number, role: GameMemberRole, signal?: AbortSignal): Promise<GameMember>;
  removeGameMember(gameId: number, userId: number, signal?: AbortSignal): Promise<void>;
  getGameInvitations(gameId: number, signal?: AbortSignal): Promise<GameInvitation[]>;
  getMyInvitations(signal?: AbortSignal): Promise<GameInvitation[]>;
  createInvitation(gameId: number, inviteeId: number, signal?: AbortSignal): Promise<GameInvitation>;
  respondInvitation(invitationId: number, action: 'accept' | 'decline', signal?: AbortSignal): Promise<GameInvitation>;
  getJoinRequests(gameId: number, signal?: AbortSignal): Promise<GameJoinRequest[]>;
  requestJoinGame(gameId: number, signal?: AbortSignal): Promise<GameJoinRequest>;
  respondJoinRequest(
    gameId: number,
    userId: number,
    action: 'accept' | 'decline',
    signal?: AbortSignal,
  ): Promise<GameJoinRequest>;
  getNpcList(query: GameNpcListQuery, signal?: AbortSignal): Promise<GameNpcListResult>;
  getNpcFolders(
    gameId: number,
    withCounts?: boolean,
    filter?: GameNpcFolderCountFilter,
    signal?: AbortSignal,
  ): Promise<GameNpcFolderListResult>;
  saveNpcFolders(gameId: number, folders: GameNpcFolder[], signal?: AbortSignal): Promise<void>;
  moveNpcToFolder(
    gameId: number,
    data: MoveGameNpcToFolderData,
    signal?: AbortSignal,
  ): Promise<{ npcId: number; folderCode: string; actualVersion: number }>;
  /** Меняет порядок НПС внутри папки; возвращает новые позиции. */
  reorderNpc(
    gameId: number,
    data: ReorderGameNpcData,
    signal?: AbortSignal,
  ): Promise<{ positions: { npcId: number; sortOrder: number }[] }>;
  getParticipantCandidates(
    query: GameParticipantCandidateQuery,
    signal?: AbortSignal,
  ): Promise<GameParticipantCandidateResult>;
  getNpc(gameId: number, npcId: number, signal?: AbortSignal): Promise<GameNpc>;
  /** NPC по одному id: игру отдаёт сервер, если актору она видна. */
  findNpc(npcId: number, signal?: AbortSignal): Promise<GameNpcRef>;
  createNpc(gameId: number, data: CreateNpcData, signal?: AbortSignal): Promise<GameNpc>;
  /** Спавн пачки существ как обычных NPC; повтор ключа возвращает тот же результат. */
  spawnBestiary(gameId: number, data: SpawnBestiaryData, signal?: AbortSignal): Promise<SpawnBestiaryResult>;
  /** Подключает вариацию пака бестиария; несовпадение ревизии — GameApiError.code. */
  attachBestiaryPack(gameId: number, variationId: number, signal?: AbortSignal): Promise<BestiaryPackAttachment>;
  detachBestiaryPack(gameId: number, variationId: number, signal?: AbortSignal): Promise<void>;
  getBestiaryPacks(gameId: number, signal?: AbortSignal): Promise<BestiaryPackAttachment[]>;
  /** Отчёт совместимости вариации с игрой без записи; доступен до подключения. */
  checkBestiaryPackCompatibility(
    gameId: number,
    variationId: number,
    creatureIds?: number[],
    signal?: AbortSignal,
  ): Promise<BestiaryPackCompatibility>;
  proposeNpc(gameId: number, data: CreateNpcData, signal?: AbortSignal): Promise<GameNpc>;
  updateNpc(npcId: number, data: UpdateNpcData, signal?: AbortSignal): Promise<GameNpc>;
  translateNpc(npcId: number, data: UpdateNpcData, signal?: AbortSignal): Promise<GameNpc>;
  /** Предпросмотр перевода НПС без записи: отчёт и отличия листа. */
  getNpcTranslationPreview(npcId: number, signal?: AbortSignal): Promise<NpcTranslationPreview>;
  /** Один батч массового перевода: курсор едет в запросе и ответе. */
  translateNpcs(
    gameId: number,
    cursorNpcId: number,
    limit: number,
    signal?: AbortSignal,
  ): Promise<NpcMassTranslateBatch>;
  moderateNpc(npcId: number, action: GameModerationAction, signal?: AbortSignal): Promise<GameNpc>;
  deleteNpc(npcId: number, signal?: AbortSignal): Promise<void>;
  setNpcTagColors(gameId: number, colors: { code: string; color: string }[], signal?: AbortSignal): Promise<void>;
  getLoot(gameId: number, signal?: AbortSignal): Promise<GameLoot[]>;
  addLoot(gameId: number, data: CreateLootData, signal?: AbortSignal): Promise<GameLoot>;
  updateLoot(lootId: number, data: CreateLootData, signal?: AbortSignal): Promise<GameLoot>;
  handoutLoot(lootIds: number[], signal?: AbortSignal): Promise<GameLoot[]>;
  toggleLootInterest(lootId: number, signal?: AbortSignal): Promise<GameLoot>;
  distributeLoot(lootId: number, data: DistributeLootData, signal?: AbortSignal): Promise<GameLoot>;
  deleteLoot(lootId: number, signal?: AbortSignal): Promise<void>;
  getInitiative(gameId: number, signal?: AbortSignal): Promise<GameInitiative>;
  saveInitiative(
    gameId: number,
    data: GameInitiative,
    signal?: AbortSignal,
    rolls?: GameInitiativeRoll[],
  ): Promise<GameInitiative>;
  rollInitiative(body: GameInitiativeRollRequest, signal?: AbortSignal): Promise<GameInitiativeRollResult>;
  getCombatOverlays(gameId: number, signal?: AbortSignal): Promise<GameCombatOverlay[]>;
  getActionModifiers(gameId: number, actorKey: CombatEntityKey, signal?: AbortSignal): Promise<GameActionModifier[]>;
  getPendingActionEffects(
    gameId: number,
    signal?: AbortSignal,
  ): Promise<Record<CombatEntityKey, PendingActionEffect[]>>;
  setCombatActionEffects(
    gameId: number,
    entityKey: CombatEntityKey,
    effects: PendingActionEffect[],
    signal?: AbortSignal,
  ): Promise<PendingActionEffect[]>;
  getProcessSessions(gameId: number, signal?: AbortSignal): Promise<Record<CombatEntityKey, ProcessSession>>;
  setProcessSession(
    gameId: number,
    entityKey: CombatEntityKey,
    session: ProcessSession | null,
    signal?: AbortSignal,
  ): Promise<ProcessSession | null>;
  getCommittedActionSessions(
    gameId: number,
    signal?: AbortSignal,
  ): Promise<Record<CombatEntityKey, CommittedActionSession>>;
  setCommittedActionSession(
    gameId: number,
    entityKey: CombatEntityKey,
    session: CommittedActionSession | null,
    signal?: AbortSignal,
  ): Promise<CommittedActionSession | null>;
  getActiveSpells(gameId: number, signal?: AbortSignal): Promise<ActiveSpell[]>;
  getActiveEffects(gameId: number, signal?: AbortSignal): Promise<GameActiveEffect[]>;
  /** Создание в моке; в real-режиме строку создаёт сервер из каста. */
  upsertActiveSpell(gameId: number, spell: ActiveSpell, signal?: AbortSignal): Promise<ActiveSpell>;
  sustainActiveSpell(body: GamePhpSustainSpellRequest, signal?: AbortSignal): Promise<GamePhpActiveSpellResult>;
  dropActiveSpell(body: GamePhpDropSpellRequest, signal?: AbortSignal): Promise<GamePhpDropSpellResult>;
  getCurrentSpeed(gameId: number, entityKey: CombatEntityKey, signal?: AbortSignal): Promise<CurrentSpeed>;
  setCurrentSpeed(
    gameId: number,
    entityKey: CombatEntityKey,
    currentSpeed: CurrentSpeed,
    signal?: AbortSignal,
  ): Promise<CurrentSpeed>;
  setCombatResource(
    gameId: number,
    entityKey: CombatEntityKey,
    ruleCode: string,
    current: DimensionalNumberValue,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  setCombatConcentrationUsedInCycle(
    gameId: number,
    entityKey: CombatEntityKey,
    used: boolean,
    signal?: AbortSignal,
  ): Promise<GameCombatOverlay>;
  setCombatWoundBandagedOnce(
    gameId: number,
    entityKey: CombatEntityKey,
    bandaged: boolean,
    signal?: AbortSignal,
  ): Promise<GameCombatOverlay>;
  addCombatState(
    gameId: number,
    entityKey: CombatEntityKey,
    state: CharacterStateValue,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  replaceCombatState(
    gameId: number,
    entityKey: CombatEntityKey,
    index: number,
    state: CharacterStateValue,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  setCombatStateValue(
    gameId: number,
    entityKey: CombatEntityKey,
    index: number,
    value?: number,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  removeCombatState(
    gameId: number,
    entityKey: CombatEntityKey,
    index: number,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  setCombatItemEquipped(
    gameId: number,
    entityKey: CombatEntityKey,
    itemId: number,
    equipped: boolean,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  setCombatItemOccupyHands(
    gameId: number,
    entityKey: CombatEntityKey,
    itemId: number,
    occupyHands: number,
    signal?: AbortSignal,
  ): Promise<GameAuthoritativeCommandResult>;
  getQuickRolls(gameId: number, signal?: AbortSignal): Promise<Record<CombatEntityKey, string[]>>;
  addQuickRoll(gameId: number, entityKey: CombatEntityKey, ruleCode: string, signal?: AbortSignal): Promise<string[]>;
  removeQuickRoll(
    gameId: number,
    entityKey: CombatEntityKey,
    ruleCode: string,
    signal?: AbortSignal,
  ): Promise<string[]>;
  getChronicle(gameId: number, signal?: AbortSignal): Promise<Chronicle>;
  getChronicleEntries(gameId: number, signal?: AbortSignal): Promise<ChronicleEntry[]>;
  createChronicleEntry(gameId: number, data: CreateChronicleEntryData, signal?: AbortSignal): Promise<ChronicleEntry>;
  updateChronicleEntry(entryId: number, data: UpdateChronicleEntryData, signal?: AbortSignal): Promise<ChronicleEntry>;
  deleteChronicleEntry(entryId: number, signal?: AbortSignal): Promise<void>;
  createCheckOffer(gameId: number, data: CreateCheckOfferData, signal?: AbortSignal): Promise<CheckOffer>;
  declareCheck(
    body: {
      gameId: number;
      battleId?: number | null;
      idempotencyKey: string;
      expectedSheetVersion: number;
      check: {
        participant: { type: 'character' | 'npc'; id: number };
        ruleCode: string;
        askedDifficulty?: { base: number; size: number };
        concentration?: number;
      };
    },
    signal?: AbortSignal,
  ): Promise<GamePhpCheckResult>;
  reviseCheckOffer(
    offerId: number,
    actorKey: CombatEntityKey,
    proposal: CheckOfferProposal,
    gameId?: number,
    signal?: AbortSignal,
  ): Promise<CheckOffer>;
  acceptCheckOffer(
    offerId: number,
    actorKey: CombatEntityKey,
    proposal?: CheckOfferProposal,
    gameId?: number,
    signal?: AbortSignal,
  ): Promise<CheckOffer>;
  cancelCheckOffer(
    offerId: number,
    actorKey: CombatEntityKey,
    gameId?: number,
    signal?: AbortSignal,
  ): Promise<CheckOffer>;
  getPendingCheckOffers(gameId: number, entityKey: CombatEntityKey, signal?: AbortSignal): Promise<CheckOffer[]>;
  getCheckOffersForEntity(gameId: number, entityKey: CombatEntityKey, signal?: AbortSignal): Promise<CheckOffer[]>;
  getCheckOffersForGame(gameId: number, signal?: AbortSignal): Promise<CheckOffer[]>;
  getCharacterList(query: { gameId: number }, signal?: AbortSignal): Promise<GameCharacterMembership[]>;
  getRoster(query: { gameId: number }, signal?: AbortSignal): Promise<GameRoster>;
  getSheets(
    query: { gameId: number; keys: { type: 'character' | 'npc'; id: number }[] },
    signal?: AbortSignal,
  ): Promise<GameSheets>;
  getBattleSheets(query: { gameId: number; battleId: number }, signal?: AbortSignal): Promise<GameBattleSheets>;
  runAction(body: GamePhpRunActionRequest, signal?: AbortSignal): Promise<GamePhpRunActionResult>;
  castSpell(body: GamePhpSpellCastRequest, signal?: AbortSignal): Promise<GamePhpSpellCastResult>;
  resolveSpellCast(
    body: {
      gameId: number;
      battleId: number;
      idempotencyKey: string;
      expectedVersion: number;
      castId: string;
      saturationSteps: number;
      burstTargets?: { type: 'character' | 'npc'; id: number; distanceIpari: number }[];
    },
    signal?: AbortSignal,
  ): Promise<GamePhpSpellCastResult>;
  abortSpellCast(
    body: {
      gameId: number;
      battleId: number;
      idempotencyKey: string;
      expectedVersion: number;
      castId: string;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpRunActionResult>;
  chainSpellHop(
    body: {
      gameId: number;
      battleId: number;
      expectedVersion: number;
      castId: string;
      target: { type: 'character' | 'npc'; id: number; distance: GamePhpSpellChainDistance };
    },
    signal?: AbortSignal,
  ): Promise<GamePhpSpellChainResult>;
  stopSpellChain(
    body: {
      gameId: number;
      battleId: number;
      expectedVersion: number;
      castId: string;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpSpellChainResult>;
  resolveStrikeWindow(
    body: {
      gameId: number;
      battleId: number;
      idempotencyKey: string;
      expectedVersion: number;
      window:
        | { row?: string; actualTarget: string }
        | { actor: { type: string; id: number }; check: string; characteristic: string }
        | { actor: { type: string; id: number }; decision: 'keep' | 'refuse' };
    },
    signal?: AbortSignal,
  ): Promise<GamePhpRunActionResult>;
  manualSheet(body: GameManualSheetRequest, signal?: AbortSignal): Promise<GameManualSheetResult>;
  endTurn(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult>;
  continueAction(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult>;
  abortAction(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult>;
  abortProcess(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      expectedSheetVersion: number;
      mode: 'normal' | 'emergency';
    },
    signal?: AbortSignal,
  ): Promise<GamePhpTurnResult>;
  cancelConcomitant(
    body: {
      gameId: number;
      idempotencyKey: string;
      battleId: number;
      expectedBattleVersion: number;
      actor: { type: 'character' | 'npc'; id: number };
      actionCode: string;
    },
    signal?: AbortSignal,
  ): Promise<{ battleId: number; version: number; cancelled: boolean }>;
}
